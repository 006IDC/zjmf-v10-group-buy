const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function element(tag = 'div') {
  const item = {
    tag, children: [], value: '', className: '', hidden: false,
    classList: { toggle() {} },
    appendChild(child) { this.children.push(child); return child; },
    addEventListener(name, handler) { this[name] = handler; },
    querySelectorAll() { return []; },
  };
  let content = '';
  Object.defineProperty(item, 'textContent', {
    get() { return content; },
    set(value) { content = String(value); item.children = []; },
  });
  return item;
}

test('管理员能翻到第 501 条拼团记录', async () => {
  const nodes = new Map();
  const get = id => {
    if (!nodes.has(id)) nodes.set(id, element());
    return nodes.get(id);
  };
  const requestedPages = [];
  const fetch = async url => {
    let data;
    if (url.includes('/groups?page=')) {
      const page = Number(new URL(url, 'http://localhost').searchParams.get('page'));
      requestedPages.push(page);
      const first = 501 - (page - 1) * 50;
      data = { count: 501, page, limit: 50, list: Array.from({ length: Math.min(50, first) }, (_, i) => ({
        group_no: 'GB-' + (first - i), product_id: 1, product_name: '基础款', mode_label: '普通团',
        joined_count: 1, target_size: 3, status: 'gathering', reserved_loss: '0.00', expire_time: 2000000000,
      })) };
    } else if (url.endsWith('/settings')) data = { settings: { normal_product_ids: [], subsidy_product_ids: [] } };
    else if (url.endsWith('/dashboard')) data = { dependency: { enabled: true }, economics: { plans: [] } };
    else if (url.endsWith('/products')) data = { list: [] };
    else throw new Error('unexpected request: ' + url);
    return { text: async () => JSON.stringify({ status: 200, data }) };
  };
  const context = {
    document: { getElementById: get, createElement: element }, fetch,
    window: { location: { pathname: '/admin/plugin/1/index.htm' } },
    localStorage: { getItem: () => '' }, clearTimeout, setTimeout,
  };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/group-buy-admin.js'), 'utf8'), context);
  await new Promise(resolve => setImmediate(resolve));
  get('cgb-refresh-groups').onclick();
  await new Promise(resolve => setImmediate(resolve));
  for (let n = 0; n < 10; n++) {
    get('cgb-groups-next').onclick();
    await new Promise(resolve => setImmediate(resolve));
  }
  assert.deepEqual(requestedPages, Array.from({ length: 11 }, (_, i) => i + 1));
  assert.equal(get('cgb-groups').children[0].children[0].textContent, 'GB-1');
  assert.equal(get('cgb-groups-next').disabled, true);
  assert.match(get('cgb-groups-page').textContent, /共 501 条/);
});

test('管理员可用准确 ID 搜到初始 500 条之外的商品并选入白名单', async () => {
  const nodes = new Map();
  const get = id => {
    if (!nodes.has(id)) nodes.set(id, element());
    return nodes.get(id);
  };
  const requests = [];
  let saved = null;
  const fetch = async (url, options = {}) => {
    requests.push(url);
    let data;
    if (url.endsWith('/settings') && options.method === 'PUT') {
      saved = JSON.parse(options.body);
      data = { expired_groups: 0 };
    }
    else if (url.endsWith('/settings')) data = { settings: { normal_product_ids: [], subsidy_product_ids: [] } };
    else if (url.endsWith('/dashboard')) data = { dependency: { enabled: true }, economics: { plans: [] } };
    else if (url.includes('/products?keywords=1')) data = { list: [{ id: 1, name: '首个可售商品', pay_type: 'onetime', hidden: 0, price: '100.00' }] };
    else if (url.endsWith('/products')) data = { list: Array.from({ length: 500 }, (_, n) => ({ id: n + 2, name: '商品' + (n + 2), pay_type: 'onetime', hidden: 0, price: '100.00' })) };
    else throw new Error('unexpected request: ' + url);
    return { text: async () => JSON.stringify({ status: 200, data }) };
  };
  const document = { getElementById: get, createElement: element };
  const context = {
    document, fetch, window: { location: { pathname: '/admin/plugin/1/index.htm' }, confirm: () => true },
    localStorage: { getItem: () => '' }, clearTimeout, setTimeout,
  };
  const source = fs.readFileSync(path.join(__dirname, '../public/group-buy-admin.js'), 'utf8');
  vm.runInNewContext(source, context, { filename: 'group-buy-admin.js' });
  await new Promise(resolve => setImmediate(resolve));
  get('cgb-normal-search').value = '1';
  get('cgb-normal-search').oninput();
  await new Promise(resolve => setTimeout(resolve, 350));
  assert.ok(requests.some(url => url.includes('/products?keywords=1')), '旧商品应通过服务端查询');
  const options = get('cgb-normal-products').children;
  const old = options.find(option => option.children.some(child => child.children.some(x => x.textContent === '首个可售商品')));
  assert.ok(old, '结果应显示准确旧商品');
  const checkbox = old.children.find(child => child.tag === 'input');
  assert.ok(checkbox && !checkbox.disabled, '商品可选');
  checkbox.checked = true;
  checkbox.onchange();
  get('cgb-normal-search').value = '';
  get('cgb-normal-search').oninput();
  get('cgb-settings-form').submit({ preventDefault() {} });
  await new Promise(resolve => setImmediate(resolve));
  assert.deepEqual(saved.normal_product_ids, [1], '搜索选择的旧商品须进入保存数据');
});

test('已选商品后来隐藏时，管理员仍可移出白名单', async () => {
  const nodes = new Map();
  const get = id => {
    if (!nodes.has(id)) nodes.set(id, element());
    return nodes.get(id);
  };
  let saved = null;
  const fetch = async (url, options = {}) => {
    let data;
    if (url.endsWith('/settings') && options.method === 'PUT') {
      saved = JSON.parse(options.body);
      data = {};
    } else if (url.endsWith('/settings')) {
      data = { settings: { normal_product_ids: [1], subsidy_product_ids: [] } };
    } else if (url.endsWith('/products')) {
      data = { list: [{ id: 1, name: '后来隐藏', hidden: 1, pay_type: 'onetime', price: '100.00' }] };
    } else if (url.endsWith('/dashboard')) {
      data = { dependency: { enabled: true }, economics: { plans: [] } };
    } else throw new Error('unexpected request: ' + url);
    return { text: async () => JSON.stringify({ status: 200, data }) };
  };
  const context = {
    document: { getElementById: get, createElement: element }, fetch,
    window: { location: { pathname: '/admin/plugin/1/index.htm' }, confirm: () => true },
    localStorage: { getItem: () => '' }, clearTimeout, setTimeout,
  };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/group-buy-admin.js'), 'utf8'), context);
  await new Promise(resolve => setImmediate(resolve));
  const option = get('cgb-normal-products').children.find(item => item.children.some(child => child.tag === 'input' && child.checked));
  assert.ok(option, '已选隐藏商品仍应显示');
  const checkbox = option.children.find(child => child.tag === 'input');
  assert.equal(checkbox.disabled, false, '已选隐藏商品须允许取消');
  checkbox.checked = false;
  checkbox.onchange();
  assert.equal(checkbox.disabled, true, '取消后不可再次选入隐藏商品');
  get('cgb-settings-form').submit({ preventDefault() {} });
  await new Promise(resolve => setImmediate(resolve));
  assert.deepEqual(saved.normal_product_ids, []);
});

test('白名单纯新增或顺序变化不提示终止，实际移除才提示', async () => {
  async function saveFrom(initialIds, changedId, checked) {
    const nodes = new Map();
    const get = id => {
      if (!nodes.has(id)) nodes.set(id, element());
      return nodes.get(id);
    };
    let confirms = 0;
    let saved = null;
    const fetch = async (url, options = {}) => {
      let data;
      if (url.endsWith('/settings') && options.method === 'PUT') {
        saved = JSON.parse(options.body);
        data = {};
      } else if (url.endsWith('/settings')) {
        data = { settings: { normal_product_ids: initialIds, subsidy_product_ids: [] } };
      } else if (url.endsWith('/products')) {
        data = { list: [3, 10, 24].map(id => ({ id, name: '商品' + id, hidden: 0, pay_type: 'onetime', price: '100.00' })) };
      } else if (url.endsWith('/dashboard')) {
        data = { dependency: { enabled: true }, economics: { plans: [] } };
      } else throw new Error('unexpected request: ' + url);
      return { text: async () => JSON.stringify({ status: 200, data }) };
    };
    const context = {
      document: { getElementById: get, createElement: element }, fetch,
      window: { location: { pathname: '/admin/plugin/1/index.htm' }, confirm: () => { confirms++; return true; } },
      localStorage: { getItem: () => '' }, clearTimeout, setTimeout,
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/group-buy-admin.js'), 'utf8'), context);
    await new Promise(resolve => setImmediate(resolve));
    if (changedId !== null) {
      const option = get('cgb-normal-products').children.find(item => item.children.some(child => child.children.some(title => title.textContent === '商品' + changedId)));
      assert.ok(option, '应显示目标商品');
      const checkbox = option.children.find(child => child.tag === 'input');
      checkbox.checked = checked;
      checkbox.onchange();
    }
    get('cgb-settings-form').submit({ preventDefault() {} });
    await new Promise(resolve => setImmediate(resolve));
    return { confirms, saved };
  }
  const added = await saveFrom([3, 10], 24, true);
  assert.equal(added.confirms, 0, '只新增商品不应弹出移除确认');
  assert.deepEqual(added.saved.normal_product_ids, [3, 10, 24]);
  const reordered = await saveFrom([10, 3], null, false);
  assert.equal(reordered.confirms, 0, '原列表仅顺序不同不应弹出移除确认');
  const removed = await saveFrom([3, 10], 3, false);
  assert.equal(removed.confirms, 1, '移除原有商品须确认');
  assert.deepEqual(removed.saved.normal_product_ids, [10]);
});

test('设置未加载完成或加载失败时禁止提交空白名单', async () => {
  for (const failure of [false, true]) {
    const nodes = new Map();
    const get = id => {
      if (!nodes.has(id)) nodes.set(id, element());
      return nodes.get(id);
    };
    let finishSettings;
    let putCount = 0;
    const fetch = async (url, options = {}) => {
      if (url.endsWith('/settings') && options.method === 'PUT') {
        putCount++;
        return { text: async () => JSON.stringify({ status: 200, data: {} }) };
      }
      if (url.endsWith('/settings')) {
        if (failure) throw new Error('synthetic GET failure');
        return new Promise(resolve => { finishSettings = resolve; });
      }
      const data = url.endsWith('/products') ? { list: [] } : { dependency: { enabled: true }, economics: { plans: [] } };
      return { text: async () => JSON.stringify({ status: 200, data }) };
    };
    const context = {
      document: { getElementById: get, createElement: element }, fetch,
      window: { location: { pathname: '/admin/plugin/1/index.htm' }, confirm: () => true },
      localStorage: { getItem: () => '' }, clearTimeout, setTimeout,
    };
    vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/group-buy-admin.js'), 'utf8'), context);
    await new Promise(resolve => setImmediate(resolve));
    get('cgb-settings-form').submit({ preventDefault() {} });
    await new Promise(resolve => setImmediate(resolve));
    assert.equal(putCount, 0, failure ? 'GET 失败后不得 PUT' : 'GET 未完成时不得 PUT');
    assert.match(get('cgb-message').textContent, /设置尚未加载，请刷新后重试/);
    if (!failure) {
      finishSettings({ text: async () => JSON.stringify({ status: 200, data: { settings: { normal_product_ids: [3], subsidy_product_ids: [] } } }) });
      await new Promise(resolve => setImmediate(resolve));
      assert.equal(putCount, 0, '加载完成不应自动补交此前拦下的保存');
    }
  }
});

test('从我的拼团选择购物车商品，确认后才按该行版本下单', async () => {
  const nodes = new Map();
  const get = id => {
    if (!nodes.has(id)) nodes.set(id, Object.assign(element(), { getAttribute() {}, setAttribute() {} }));
    return nodes.get(id);
  };
  const flatten = parent => [parent, ...parent.children.flatMap(flatten)];
  const find = label => flatten(get('cgb-client-mine')).find(n => n.textContent.includes(label));
  const tick = () => new Promise(resolve => setImmediate(resolve));
  let boot, submitted, confirmed = false;
  const fetch = async (url, options) => {
    let data = { memberships: [{ member_id: 42, product_name: '测试商品',
      status: 'issued', group_status: 'success', can_checkout: true, buy_url: '/cart/goods.htm?id=3' }] };
    if (url.endsWith('/quote?member_id=42')) data = { list: [
      { position: 0, reason: '请移除促销' }, { position: 1, amount: '17.99', version: 'current' }
    ] };
    if (url.endsWith('/checkout')) {
      submitted = JSON.parse(options.body);
      data = { order_id: 91, amount: '17.99' };
    }
    return { text: async () => JSON.stringify({ status: 200, data }) };
  };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/group-buy-client.js'), 'utf8'), {
    document: { getElementById: get, createElement: element, addEventListener() {} },
    window: { location: { search: '' }, confirm: () => confirmed, addEventListener(name, fn) { boot = fn; } },
    localStorage: { getItem() {} }, fetch, URLSearchParams, setTimeout() {}, clearTimeout() {}
  });
  boot();
  await tick();
  assert.equal(find('去选购').href, '/cart/goods.htm?id=3');
  find('查看购物车团价').onclick();
  await tick();
  assert.equal(find('请移除促销').tag, 'p');
  find('17.99').onclick();
  assert.equal(submitted, undefined);
  confirmed = true;
  find('17.99').onclick();
  await tick();
  assert.deepEqual(submitted, { member_id: 42, position: 1, version: 'current' });
  assert.equal(find('查看订单').href, '/finance.htm');
});

test('下单响应丢失后按准确成员回查订单，并禁止再次提交', async () => {
  for (const linked of [true, false]) {
  const nodes = new Map();
  const get = id => {
    if (!nodes.has(id)) nodes.set(id, Object.assign(element(), { getAttribute() {}, setAttribute() {} }));
    return nodes.get(id);
  };
  const flatten = parent => [parent, ...parent.children.flatMap(flatten)];
  const find = label => flatten(get('cgb-client-mine')).find(n => n.textContent.includes(label));
  const tick = () => new Promise(resolve => setImmediate(resolve));
  let boot, posts = 0, lookedUp = false;
  const fetch = async (url, options = {}) => {
    let data = { memberships: [{ member_id: 42, product_name: '测试商品',
      status: 'issued', group_status: 'success', can_checkout: true, buy_url: '/cart/goods.htm?id=3' }] };
    if (url.endsWith('/quote?member_id=42')) data = { list: [{ position: 0, amount: '0.00', version: 'current' }] };
    if (url.endsWith('/checkout')) { posts++; return { status: 502, text: async () => '<html>gateway failure</html>' }; }
    if (url.includes('/memberships?member_id=42')) {
      lookedUp = true;
      data = { list: linked ? [{ member_id: 42, order_id: 91, status: 'used' }] :
        [{ member_id: 42, order_id: 0, status: 'issued' }] };
    }
    return { status: 200, text: async () => JSON.stringify({ status: 200, data }) };
  };
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/group-buy-client.js'), 'utf8'), {
    document: { getElementById: get, createElement: element, addEventListener() {} },
    window: { location: { search: '' }, confirm: () => true, addEventListener(name, fn) { boot = fn; } },
    localStorage: { getItem() {} }, fetch, URLSearchParams, setTimeout() {}, clearTimeout() {}
  });
  boot(); await tick();
  find('查看购物车团价').onclick(); await tick();
  find('0.00').onclick(); await tick(); await tick();
  assert.equal(lookedUp, true);
  if (linked) assert.match(find('订单 #91').textContent, /订单 #91/);
  else assert.match(find('下单结果未知').textContent, /暂勿重复下单/);
  assert.equal(find('查看订单').href, '/finance.htm');
  assert.equal(find('0.00'), undefined);
  assert.equal(posts, 1);
  }
});
