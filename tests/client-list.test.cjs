const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

function element() {
  const attrs = {};
  const item = { children: [], hidden: false, style: {}, classList: { toggle() {} },
    appendChild(child) { this.children.push(child); return child; }, querySelectorAll() { return []; },
    setAttribute(name,value) { attrs[name]=value; }, getAttribute(name) { return attrs[name]; } };
  let value = '';
  Object.defineProperty(item, 'textContent', { get() { return value; }, set(text) { value = String(text); item.children = []; } });
  return item;
}

const member = id => ({ member_id: id, group_no: 'GB-' + id, product_name: '商品 ' + id,
  mode_label: '普通团', joined_count: 1, target_size: 3, status: 'joined', group_status: 'gathering' });
const group = id => ({ id, group_no: 'GB-' + id, product_id: 1, product_name: '商品 ' + id,
  mode_label: '普通团', mode: 'normal', joined_count: 1, target_size: 3, remaining: 2, expire_time: 2000000000 });

async function boot(fetch, search = '') {
  const nodes = new Map();
  const get = id => { if (!nodes.has(id)) nodes.set(id, element()); return nodes.get(id); };
  const mine = get('mineTab');
  mine.setAttribute('data-client-tab', 'mine');
  const groups = get('groupsTab');
  groups.setAttribute('data-client-tab', 'groups');
  get('cgb-client').querySelectorAll = sel => sel === '[data-client-tab]' ? [mine, groups] : [];
  let start;
  vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/group-buy-client.js'), 'utf8'), {
    document: { getElementById: get, createElement: element, addEventListener() {} },
    window: { confirm: () => true, location: { search }, addEventListener(name, fn) { start = fn; } },
    localStorage: { getItem() {} }, fetch, URLSearchParams, setTimeout() {}, clearTimeout() {}
  });
  start();
  await new Promise(resolve => setImmediate(resolve));
  return { get, tick: () => new Promise(resolve => setImmediate(resolve)) };
}

test('我的拼团插入新记录后，加载更多不重复且不漏最后一条', async () => {
  const urls = [];
  const fetch = async url => {
    urls.push(url);
    const data = url.endsWith('/community_group_buy')
      ? { products: { normal: [], subsidy: [] }, rules: {}, open_groups: [], open_groups_count: 0,
        memberships: Array.from({ length: 20 }, (_, i) => member(40 - i)), memberships_count: 40,
        memberships_has_more: true }
      : { list: Array.from({ length: 20 }, (_, i) => member(20 - i)), count: 41, has_more: false };
    return { status: 200, text: async () => JSON.stringify({ status: 200, data }) };
  };
  const { get, tick } = await boot(fetch);
  get('cgb-mine-more').onclick(); await tick();
  assert.match(urls[1], /\/memberships\?before_id=21/);
  assert.equal(get('cgb-client-mine').children.length, 40);
  assert.equal(get('cgb-client-mine').children[39].children[0].children[0].children[1].textContent.includes('GB-1'), true);
  assert.equal(get('cgb-mine-more').hidden, true);
});

test('大厅前页团移除后，仍从末条编号继续加载', async () => {
  const urls = [];
  const fetch = async url => {
    urls.push(url);
    const data = url.endsWith('/community_group_buy')
      ? { products: { normal: [], subsidy: [] }, rules: {}, memberships: [], memberships_count: 0,
        open_groups: Array.from({ length: 20 }, (_, i) => group(40 - i)), open_groups_count: 40,
        open_groups_has_more: true }
      : { list: Array.from({ length: 20 }, (_, i) => group(20 - i)), count: 39, has_more: false };
    return { status: 200, text: async () => JSON.stringify({ status: 200, data }) };
  };
  const { get, tick } = await boot(fetch);
  get('cgb-groups-more').onclick(); await tick();
  assert.match(urls[1], /\/groups\?before_id=21/);
  assert.equal(get('cgb-client-groups').children.length, 40);
  assert.equal(get('cgb-groups-more').hidden, true);
});

test('刷新后忽略较早的加载更多响应', async () => {
  let releaseMore;
  let reads = 0;
  const fetch = async url => {
    if (url.includes('/memberships?before_id=')) return new Promise(resolve => { releaseMore = resolve; });
    reads++;
    const ids = reads === 1 ? Array.from({ length: 20 }, (_, i) => 40 - i) : [41, 40];
    return { status: 200, text: async () => JSON.stringify({ status: 200, data: {
      products: { normal: [], subsidy: [] }, rules: {}, open_groups: [], memberships: ids.map(member),
      memberships_has_more: reads === 1
    } }) };
  };
  const { get, tick } = await boot(fetch);
  get('cgb-mine-more').onclick(); await tick();
  get('cgb-client-refresh').onclick(); await tick();
  releaseMore({ status: 200, text: async () => JSON.stringify({ status: 200, data: {
    list: [member(20)], has_more: false
  } }) });
  await tick();
  assert.equal(get('cgb-client-mine').children.length, 2);
  assert.equal(get('cgb-mine-more').hidden, true);
});

test('旧页面重复参团已过期团不会提示参团成功', async () => {
  let reads = 0;
  const fetch = async (url, options = {}) => {
    let data;
    if (options.method === 'POST') data = { group_id: 7, status: 'expired', replayed: true };
    else {
      reads++;
      data = { products: { normal: [], subsidy: [] }, rules: {}, memberships: [], open_groups: reads === 1 ? [group(7)] : [] };
    }
    return { status: 200, text: async () => JSON.stringify({ status: 200, data }) };
  };
  const { get, tick } = await boot(fetch);
  const card = get('cgb-client-groups').children[0];
  card.children[card.children.length - 1].children[0].onclick();
  await tick(); await tick();
  assert.match(get('cgb-client-message').textContent, /已过期/);
  assert.doesNotMatch(get('cgb-client-message').textContent, /参团成功/);
});

test('邀请团详情暂时请求失败后，刷新仍能找到目标团', async () => {
  let lookup = 0;
  const fetch = async url => {
    if (url.endsWith('/group/7')) {
      lookup++;
      if (lookup === 1) throw new Error('offline');
      return {status:200,text:async()=>JSON.stringify({status:200,data:{group:{...group(7),status:'gathering'}}})};
    }
    return {status:200,text:async()=>JSON.stringify({status:200,data:{
      products:{normal:[],subsidy:[]},rules:{},memberships:[],open_groups:[]
    }})};
  };
  const {get,tick} = await boot(fetch,'?join_group=7');
  assert.equal(lookup,1);
  assert.match(get('cgb-client-message').textContent,/刷新重试/);
  get('cgb-client-refresh').onclick();
  await tick();await tick();
  assert.equal(lookup,2,'刷新应重新查找尚未确认的邀请团');
  assert.equal(get('cgb-client-groups').children[0].getAttribute('data-group-id'),7);
});

test('邀请团确定不存在时，仍显示已结束提示', async () => {
  const fetch = async url => {
    if (url.endsWith('/group/7')) return {
      status:404,text:async()=>JSON.stringify({status:404,msg:'拼团不存在'})
    };
    return {status:200,text:async()=>JSON.stringify({status:200,data:{
      products:{normal:[],subsidy:[]},rules:{},memberships:[],open_groups:[]
    }})};
  };
  const {get} = await boot(fetch,'?join_group=7');
  assert.match(get('cgb-client-message').textContent,/已成团、已过期或不再开放/);
});

test('其他客户完成参团后，团长和第二位成员进入权益页即可看到团价入口', async () => {
  for (const count of [1, 2]) {
    let complete = false;
    const fetch = async () => {
      const item = { ...member(1), joined_count: count };
      if (complete) Object.assign(item, { joined_count: 3, status: 'issued', group_status: 'success',
        can_checkout: true, buy_url: '/cart/goods.htm?id=3' });
      const data = { products: { normal: [], subsidy: [] }, rules: {}, open_groups: [], memberships: [item] };
      return { status: 200, text: async () => JSON.stringify({ status: 200, data }) };
    };
    const { get, tick } = await boot(fetch);
    const content = n => n.textContent + n.children.map(content).join('');
    const mine = () => content(get('cgb-client-mine'));
    assert.match(mine(), /待成团/);
    complete = true;
    get('mineTab').onclick();
    await tick();
    assert.ok(mine().includes('3/3 人'));
    assert.match(mine(), /查看购物车团价/);
    assert.doesNotMatch(mine(), /待成团/);
  }
});

test('已满的团在重新进入广场时退出可参团列表', async () => {
  let full = false;
  const fetch = async () => {
    const data = { products: { normal: [], subsidy: [] }, rules: {}, open_groups: full ? [] : [group(1)], memberships: [] };
    return { status: 200, text: async () => JSON.stringify({ status: 200, data }) };
  };
  const { get, tick } = await boot(fetch);
  assert.ok(get('cgb-client-groups').children[0].children.length);
  full = true;
  get('groupsTab').onclick();
  await tick();
  assert.match(get('cgb-client-groups').children[0].textContent, /暂无等待成员/);
});

test('团价下单成功或回查到订单后，卡片不再提示待使用或继续选购', async () => {
  for (const retry of [false, true]) {
    const item = { ...member(1), joined_count: 3, status: 'issued', group_status: 'success',
      can_checkout: true, buy_url: '/cart/goods.htm?id=3' };
    const fetch = async url => {
      let data = { products: { normal: [], subsidy: [] }, rules: {}, open_groups: [], memberships: [item] };
      if (url.includes('/quote?')) data = { list: [{ amount: '140.40', position: 0, version: 'a' }] };
      if (url.endsWith('/checkout')) {
        if (retry) throw new Error('response lost');
        data = { order_id: 18 };
      }
      if (url.includes('/memberships?')) data = { list: [{ ...item, status: 'locked', order_id: 18 }] };
      return { status: 200, text: async () => JSON.stringify({ status: 200, data }) };
    };
    const { get, tick } = await boot(fetch);
    const flatten = n => [n, ...n.children.flatMap(flatten)];
    const nodes = () => flatten(get('cgb-client-mine'));
    nodes().find(n => n.textContent === '查看购物车团价').onclick();
    await tick();
    nodes().find(n => n.textContent.endsWith('下单')).onclick();
    await tick();
    const shown = nodes().map(n => n.textContent).join('');
    assert.match(shown, /已关联订单/);
    assert.match(shown, /#18/);
    assert.match(shown, /查看订单/);
    assert.doesNotMatch(shown, /待使用|去选购|查看购物车团价/);
  }
});
