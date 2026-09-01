<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import { storeToRefs } from 'pinia'

import type { Product } from '../composables/useInventory'
import { useInventoryStore } from '../stores/inventory'

const store = useInventoryStore()
const { products } = storeToRefs(store)
const loading = ref(true)
const error = ref('')

function totalProductStock(product: Product) {
  return product.stocks.reduce((total, stock) => total + stock.current_stock, 0)
}

const totalStock = computed(() => products.value.reduce((total, product) => total + totalProductStock(product), 0))

async function loadProducts() {
  loading.value = true
  error.value = ''

  try {
    await store.loadProducts()
  } catch (caughtError) {
    error.value = caughtError instanceof Error ? caughtError.message : 'Produk tidak dapat dimuat.'
  } finally {
    loading.value = false
  }
}

onMounted(loadProducts)
</script>

<template>
  <section class="page">
    <header class="page-header">
      <h1>Daftar Produk</h1>
      <p>Pilih produk untuk melihat stok per gudang dan riwayat pergerakannya.</p>
    </header>

    <div class="summary">
      <span>Total stok keseluruhan</span>
      <strong>{{ totalStock.toLocaleString('id-ID') }}</strong>
      <span>{{ products.length }} produk</span>
    </div>

    <div class="panel">
      <div class="row">
        <h2>Produk</h2>
        <button class="text-button" type="button" :disabled="loading" @click="loadProducts">
          Muat ulang
        </button>
      </div>

      <p v-if="loading" class="loading" role="status">Memuat produk...</p>
      <p v-else-if="error" class="status error" role="alert">{{ error }}</p>
      <p v-else-if="products.length === 0" class="empty">Belum ada produk.</p>

      <div v-else class="table-wrap">
        <table>
          <thead>
            <tr>
              <th>Produk</th>
              <th>SKU</th>
              <th class="number">Total stok</th>
              <th>Detail</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="product in products" :key="product.id">
              <td>{{ product.name }}</td>
              <td>{{ product.sku }}</td>
              <td class="number">{{ totalProductStock(product).toLocaleString('id-ID') }}</td>
              <td><RouterLink class="link" :to="`/products/${product.id}`">Lihat detail</RouterLink></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </section>
</template>
