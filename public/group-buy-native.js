(function (window) {
  var prior = window.onload;
  window.onload = function () {

    var segment = window.location.pathname.split('/').filter(Boolean)[0] || 'admin';
    var base = '/' + segment + '/v1/six_group_buy';
    function columns() { return Array.prototype.slice.call(arguments).map(function (item) { return { colKey: item[0], title: item[1], width: item[2] }; }); }
    new Vue({
      components: { comConfig, comPagination },
      data: function () { return {
        tab: 'settings', removing:false, groupsRequest:0, loading: false, groupsLoading: false, saving: false, ready: false,
        dashboard: {},
        products: [], searchResults: { normal: null, subsidy: null }, normalKeyword: '', subsidyKeyword: '',
        normalPage: 1, subsidyPage: 1, productPageSize: 20, normalIds: [], subsidyIds: [], original: null,
        form: { subsidy_enabled: false, subsidy_budget: 0, subsidy_lifetime_limit: 1, group_expire_minutes: 1440, claim_expire_minutes: 1440 },
        groups: [], groupsPage: 1, groupsLimit: 50, groupsCount: 0, searchTimers: { normal: 0, subsidy: 0 },
        productColumns: columns(['selected', '选择', 80], ['id', 'ID', 80], ['name', '商品'], ['price', '基础售价', 120], ['status', '状态', 120]),
        subsidyColumns: columns(['selected', '选择', 80], ['id', 'ID', 80], ['name', '商品'], ['price', '基础售价', 120], ['loss', '预留亏损', 130], ['status', '状态', 120]),
        groupColumns: columns(['group_no', '团号', 180], ['product', '商品', 180], ['mode_label', '模式', 120], ['progress', '进度', 100], ['status', '状态', 120], ['loss', '预留亏损', 120], ['time', '成团/截止', 180])
      }; },
      computed: {
        canManage: function () { return this.$checkPermission('auth_six_group_buy_manage'); },
        normalProducts: function () { return this.visibleProducts('normal').slice((this.normalPage - 1) * this.productPageSize, this.normalPage * this.productPageSize); },
        subsidyProducts: function () { return this.visibleProducts('subsidy').slice((this.subsidyPage - 1) * this.productPageSize, this.subsidyPage * this.productPageSize); }
      },
      methods: {
        request: function (path, options) {
          options = options || {}; options.credentials = 'same-origin';
          options.headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
          var jwt = localStorage.getItem('backJwt'); if (jwt) options.headers.Authorization = 'Bearer ' + jwt;
          if (options.body) options.headers['Content-Type'] = 'application/json';
          return fetch(base + path, options).then(function (res) { return res.text(); }).then(function (text) {
            var payload; try { payload = JSON.parse(text); } catch (e) { throw new Error('服务暂时异常，请稍后重试'); }
            if (!payload || Number(payload.status) !== 200) throw new Error(payload && payload.msg || '请求失败');
            return payload.data || {};
          }).catch(function (error) { throw new Error(error && error.message || '未能确认结果，请刷新核对'); });
        },
        money: function (value) { var n = Number(value || 0); return Number.isFinite(n) ? n.toFixed(2) : '0.00'; },
        date: function (value) { return Number(value) > 0 ? new Date(Number(value) * 1000).toLocaleString() : '-'; },
        selectable: function (product) { return !Number(product.hidden) && String(product.pay_type) !== 'free'; },
        visibleProducts: function (mode) {
          var keyword = String(mode === 'normal' ? this.normalKeyword : this.subsidyKeyword).trim().toLowerCase();
          var source = keyword && this.searchResults[mode] ? this.searchResults[mode] : this.products;
          return source.filter(function (product) { return !keyword || String(product.id).includes(keyword) || String(product.name || '').toLowerCase().includes(keyword); });
        },
        productPagination: function (mode) { return { current: mode === 'normal' ? this.normalPage : this.subsidyPage, pageSize: this.productPageSize, total: this.visibleProducts(mode).length }; },
        changeList: function (mode) {
          var old = ((this.original||{})[mode+'_product_ids'] || []).map(Number);
          var ids = mode==='normal' ? this.normalIds : this.subsidyIds;
          var names = new Map(this.products.map(function(p){return [Number(p.id),p.name];}));
          function label(id){return (names.get(id)||'商品')+' #'+id;}
          return {
            added: ids.filter(function(id){return !old.includes(id);}).map(label),
            removed: old.filter(function(id){return !ids.includes(id);}).map(label)
          };
        },
        changeText: function(mode){
          var change=this.changeList(mode);
          return (mode==='normal'?'基础拼团':'补贴拼团')+' · 新增 '+change.added.length+' 款，移出 '+change.removed.length+' 款';
        },
        selectPage: function(mode,checked) {
          if(!this.ready||!this.canManage||this.saving)return;
          var self=this;
          (mode==='normal'?this.normalProducts:this.subsidyProducts).forEach(function(row){
            self.toggleProduct(mode,row,checked);
          });
        },
        toggleProduct: function (mode, product, checked) {
          if(!this.canManage || this.saving || (checked && !this.selectable(product)))return;
          var list = mode === 'normal' ? this.normalIds : this.subsidyIds;
          var id = Number(product.id), at = list.indexOf(id);
          if (checked && at < 0) list.push(id);
          if (!checked && at >= 0) list.splice(at, 1);
          list.sort(function (a, b) { return a - b; });
        },
        searchProducts: function (mode) {
          var self = this, keyword = String(mode === 'normal' ? this.normalKeyword : this.subsidyKeyword).trim();
          clearTimeout(this.searchTimers[mode]); this.$set(this.searchResults, mode, null);
          if (mode === 'normal') this.normalPage = 1; else this.subsidyPage = 1;
          if (!keyword) return;
          this.searchTimers[mode] = setTimeout(function () {
            self.request('/products?keywords=' + encodeURIComponent(keyword)).then(function (data) {
              if (String(mode === 'normal' ? self.normalKeyword : self.subsidyKeyword).trim() !== keyword) return;
              self.$set(self.searchResults, mode, data.list || []);
              (data.list || []).forEach(function (product) {
                if (!self.products.some(function (p) { return Number(p.id) === Number(product.id); })) self.products.push(product);
              });
            }).catch(function (error) { self.$message.error(error.message); });
          }, 250);
        },
        changeTab: function (tab) { if (tab === 'groups') this.loadGroups(false); },
        changeGroupsPage: function (page) { return this.loadGroups(false,page.current); },
        loadGroups: function (showResult,target) {
          var seq=++this.groupsRequest, page=target||this.groupsPage;
          var self = this; this.groupsLoading = true;
          return this.request('/groups?page=' + page).then(function (data) {
            if(seq!==self.groupsRequest)return;
            var last=Math.max(1,Math.ceil(Number(data.count||0)/Number(data.limit||50)));
            if(page>last)return self.loadGroups(false,last);
            self.groupsPage=page;
            self.groups = data.list || []; self.groupsCount = Number(data.count || 0); self.groupsLimit = Number(data.limit || 50);
            if (showResult) self.$message.success('拼团记录已更新');
          }).catch(function (error) { if(seq===self.groupsRequest)self.$message.error(error.message); }).finally(function () { if(seq===self.groupsRequest)self.groupsLoading = false; });
        },
        confirmRemoval: function(){if(!this.removing)return;this.removing=false;return this.saveSettings(true);},
        saveSettings: function (confirmed) {
          if (this.saving || !this.ready || !this.canManage) return;
          var self = this, old = this.original;
          var removed = (old.normal_product_ids || []).some(function (id) { return !self.normalIds.includes(Number(id)); }) ||
            (old.subsidy_product_ids || []).some(function (id) { return !self.subsidyIds.includes(Number(id)); }) ||
            (Number(old.subsidy_enabled) === 1 && !this.form.subsidy_enabled);
          if(removed && confirmed!==true){this.removing=true;return;}
          var f=this.form;
          if(!/^\d+(?:[.]\d{1,2})?$/.test(String(f.subsidy_budget)) ||
             ![f.group_expire_minutes,f.claim_expire_minutes].every(function(n){return Number.isInteger(n)&&n>=10&&n<=43200;}) ||
             !Number.isInteger(f.subsidy_lifetime_limit)||f.subsidy_lifetime_limit<1||f.subsidy_lifetime_limit>100){
            this.$message.error('请核对补贴预算、享受次数和有效时间。');return;
          }
          this.saving = true;
          var body = { edit_version: old.edit_version, normal_product_ids: this.normalIds, subsidy_product_ids: this.subsidyIds,
            subsidy_enabled: this.form.subsidy_enabled ? 1 : 0, subsidy_budget: String(this.form.subsidy_budget),
            subsidy_lifetime_limit: Number(this.form.subsidy_lifetime_limit || 1), group_expire_minutes: Number(this.form.group_expire_minutes || 1440),
            claim_expire_minutes: Number(this.form.claim_expire_minutes || 1440) };
          return this.request('/settings', { method: 'PUT', body: JSON.stringify(body) }).then(function (result) {
            return Promise.all([self.loadSettings(), self.loadDashboard()]).then(function () { self.$message.success('白名单与风控设置已保存' + (Number(result.expired_groups) ? '，已终止 ' + result.expired_groups + ' 个未成团' : '')); }, function () {
              self.$message.warning('设置已保存，但页面刷新未完成，请手动刷新核对');
            });
          }).catch(function (error) { self.$message.error(error.message); }).finally(function () { self.saving = false; });
        },
        loadSettings: function () {
          var self = this; this.ready = false;
          return this.request('/settings').then(function (data) {
            if(!data.settings || !Array.isArray(data.settings.normal_product_ids) || !Array.isArray(data.settings.subsidy_product_ids))throw new Error('白名单数据不完整，请刷新后重试');
            var settings = data.settings; self.original = JSON.parse(JSON.stringify(settings));
            self.normalIds = (settings.normal_product_ids || []).map(Number); self.subsidyIds = (settings.subsidy_product_ids || []).map(Number);
            self.form = { subsidy_enabled: Number(settings.subsidy_enabled) === 1, subsidy_budget: Number(settings.subsidy_budget || 0),
              subsidy_lifetime_limit: Number(settings.subsidy_lifetime_limit || 1), group_expire_minutes: Number(settings.group_expire_minutes || 1440),
              claim_expire_minutes: Number(settings.claim_expire_minutes || 1440) };
            self.ready = true;
          });
        },
        loadDashboard: function () { var self = this; return this.request('/dashboard').then(function (data) { self.dashboard = data; }); }
      },
      mounted: function () {
        var self = this; this.loading = true;
        Promise.all([this.request('/products').then(function (data) { self.products = data.list || []; }), this.loadSettings(), this.loadDashboard()])
          .catch(function (error) { self.$message.error(error.message); }).finally(function () { self.loading = false; });
      }
    }).$mount('#content');
    if (prior) prior();
  };
})(window);
