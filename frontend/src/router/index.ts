import { createRouter, createWebHashHistory } from 'vue-router'

import ProductListView from '../views/ProductListView.vue'
import ProductDetailView from '../views/ProductDetailView.vue'
import StockInView from '../views/StockInView.vue'
import StockOutView from '../views/StockOutView.vue'
import TransferStockView from '../views/TransferStockView.vue'

export default createRouter({
  history: createWebHashHistory(),
  routes: [
    { path: '/', component: ProductListView },
    { path: '/products/:id', component: ProductDetailView },
    { path: '/stock-in', component: StockInView },
    { path: '/stock-out', component: StockOutView },
    { path: '/stock/transfer', component: TransferStockView },
  ],
})
