const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/group-buy-native.js'), 'utf8');
function mount(fetch, confirm = () => true) {
  let options, instance;
  function Vue(config) { options = config; this.$mount = () => { instance = this; return this; }; }
  const window = { location: { pathname: '/admin/plugin/1/index.htm' }, confirm };
  vm.runInNewContext(source, { window, Vue, comConfig: {}, comPagination: {}, fetch, localStorage: { getItem: () => '' }, setTimeout, clearTimeout });
  window.onload();
  const data = options.data(); Object.assign(instance, data);
  instance.$message = { success() {}, error(message) { throw new Error(message); } };
  instance.$checkPermission = () => true;
  for (const [key, getter] of Object.entries(options.computed)) Object.defineProperty(instance, key, { get: () => getter.call(instance) });
  instance.$set = (obj, key, value) => { obj[key] = value; };
  for (const [key, method] of Object.entries(options.methods)) instance[key] = method.bind(instance);
  return { instance, options };
}
function response(data) { return { text: async () => JSON.stringify({ status: 200, data }) }; }
test('原生后台可翻到第 501 条拼团记录', async () => {
  const pages = [];
  const { instance } = mount(async url => { pages.push(url); return response({ count: 501, limit: 50, list: [{ group_no: 'GB-1', product_id: 1 }] }); });
  for (let page = 1; page <= 11; page++) { instance.groupsPage = page; await instance.loadGroups(false); }
  assert.deepEqual(pages.map(url => Number(new URL(url, 'http://local').searchParams.get('page'))), Array.from({ length: 11 }, (_, i) => i + 1));
  assert.equal(instance.groupsCount, 501);
});
test('原生后台准确搜索白名单外商品并保留已隐藏商品可移出', async () => {
  const { instance } = mount(async () => response({ list: [{ id: 1, name: '基础款', hidden: 0, pay_type: 'onetime' }] }));
  instance.products = [{ id: 2, name: '旧商品', hidden: 1, pay_type: 'onetime' }];
  instance.normalIds = [2]; instance.normalKeyword = '1'; instance.searchProducts('normal');
  await new Promise(resolve => setTimeout(resolve, 280));
  assert.equal(instance.searchResults.normal[0].id, 1);
  instance.toggleProduct('normal', { id: 1 }, true);
  instance.toggleProduct('normal', { id: 2 }, false);
  assert.deepEqual(Array.from(instance.normalIds), [1]);
});
test('原生后台保存前只对移除或关闭补贴要求确认', async () => {
  let calls = 0, confirms = 0, saved;
  const { instance } = mount(async (url, options = {}) => {
    if (options.method === 'PUT') { calls++; saved = JSON.parse(options.body); return response({ expired_groups: 0 }); }
    return response({ settings: { normal_product_ids: [1], subsidy_product_ids: [], subsidy_enabled: 0 } });
  }, () => { confirms++; return false; });
  await instance.loadSettings();
  instance.normalIds = [1, 2]; await instance.saveSettings();
  assert.equal(calls, 1); assert.equal(confirms, 0); assert.deepEqual(saved.normal_product_ids, [1, 2]);
  instance.normalIds = [2]; await instance.saveSettings();
  assert.equal(calls, 1); assert.equal(instance.removing,true);
  instance.removing=false;await instance.confirmRemoval();assert.equal(calls,1);
  await instance.saveSettings();await instance.confirmRemoval();assert.equal(calls,2);
});

test('跨页操作仅影响本页，跳过免费及隐藏商品并显示准确差异', () => {
  const {instance:v}=mount(()=>{throw Error('no network on selection')});
  v.original={normal_product_ids:[5],subsidy_product_ids:[8]};
  v.ready=true; v.normalIds=[5];v.subsidyIds=[8];v.productPageSize=3;
  v.products=[{id:1,name:'西安'},{id:2,name:'西安',hidden:1},{id:3,pay_type:'free'},{id:5,name:'厦门'}];
  v.selectPage('normal',true);
  assert.deepEqual(v.normalIds,[1,5]);
  v.normalPage=2;v.selectPage('normal',false);
  assert.deepEqual(v.normalIds,[1]);assert.deepEqual(v.subsidyIds,[8]);
  assert.equal(v.changeList('normal').removed[0],'厦门 #5');
  v.$checkPermission=()=>false;v.selectPage('normal',true);
  assert.deepEqual(v.normalIds,[1]);
});
