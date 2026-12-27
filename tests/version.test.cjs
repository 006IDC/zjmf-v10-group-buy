const vm=require('node:vm'),fs=require('node:fs'),assert=require('node:assert/strict');
const dir=process.env.SIX_PACKAGE_ROOT || __dirname+'/..';
function mount(file){
 let app;
 const ctx={window:{location:{pathname:'/admin/plugin/1/index.htm'}},comConfig:{},comPagination:{},document:{getElementById(){}},URLSearchParams,
  Vue:function(o){app=Object.assign(this,o.data(),o.methods,{$mount(){},$message:{error(e){throw Error(e)},warning(e){throw Error(e)},success(){}},$set(obj,k,v){obj[k]=v}})}};
 vm.runInNewContext(fs.readFileSync(dir+'/'+file,'utf8'),ctx);
 ctx.window.onload();app.canManage=true;return app;
}
(async()=>{
 const g=mount('public/group-buy-native.js');
 let saved;
 g.request=async(path,opt)=>{if(opt?.body){saved=JSON.parse(opt.body);return {expired_groups:0}}return {settings:{edit_version:'abc',normal_product_ids:[7],subsidy_product_ids:[],subsidy_enabled:0}}};
 await g.loadSettings();g.form.claim_expire_minutes=120;await g.saveSettings();
 assert.equal(saved.edit_version,'abc');assert.equal(saved.claim_expire_minutes,120);assert.equal(saved.normal_product_ids[0],7);console.log('CHECK group_form PASS');
})().catch(e=>{console.error(e);process.exitCode=1});
