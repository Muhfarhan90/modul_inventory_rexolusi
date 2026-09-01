<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { storeToRefs } from 'pinia'

import type { MovementType } from '../composables/useInventory'
import { useInventoryStore } from '../stores/inventory'

type MovementFilter = 'all' | MovementType

const route = useRoute()
const store = useInventoryStore()
const { products, movements } = storeToRefs(store)
const loading = ref(true)
const error = ref('')
const filter = ref<MovementFilter>('all')

const productId = computed(() => Number(route.params.id))
const product = computed(() => store.productById(productId.value))
const productMovements = computed(() => movements.value[productId.value] ?? [])
const filteredMovements = computed(() => {
  if (filter.value === 'all') return productMovements.value
  return productMovements.value.filter((movement) => movement.type === filter.value)
})

function formatDate(date: string) {
  return new Date(date).toLocaleString('id-ID')
}

async function loadDetail() {
  loading.value = true
  error.value = ''

  try {
    if (products.value.length === 0) await store.loadProducts()
    if (!store.productById(productId.value)) throw new Error('Produk tidak ditemukan.')
    await store.loadMovements(productId.value)
  } catch (caughtError) {
    error.value = caughtError instanceof Error ? caughtError.message : 'Detail produk tidak dapat dimuat.'
  } finally {
    loading.value = false
  }
}

watch(productId, loadDetail, { immediate: true })
</script>

<template>
  <section class="page">
    <header class="page-header">
      <h1>{{ product?.name ?? 'Detail Produk' }}</h1>
      <p v-if="product">{{ product.sku }} · {{ product.unit }}</p>
    </header>

    <p v-if="loading" class="loading" role="status">Memuat stok dan riwayat...</p>
    <p v-else-if="error" class="status error" role="alert">{{ error }}</p>

    <template v-else-if="product">
      <div class="panel">
        <h2>Stok per gudang</h2>
        <div class="table-wrap">
          <table>
            <thead>
              <tr><th>Gudang</th><th>Lokasi</th><th class="number">Stok</th></tr>
            </thead>
            <tbody>
              <tr v-for="stock in product.stocks" :key="stock.warehouse_id">
                <td>{{ stock.warehouse_name }}</td>
                <td>{{ stock.location }}</td>
                <td class="number">{{ stock.current_stock }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div class="panel filters">
        <div class="row">
          <h2>Riwayat pergerakan</h2>
          <select v-model="filter" aria-label="Filter jenis pergerakan">
            <option value="all">Semua tipe</option>
            <option value="in">Stok masuk</option>
            <option value="out">Stok keluar</option>
            <option value="transfer">Transfer</option>
          </select>
        </div>

        <p v-if="filteredMovements.length === 0" class="empty">Belum ada riwayat untuk filter ini.</p>
        <div v-else class="table-wrap">
          <table>
            <thead>
              <tr><th>Tanggal</th><th>Tipe</th><th>Gudang</th><th class="number">Jumlah</th><th>Catatan</th></tr>
            </thead>
            <tbody>
              <tr v-for="movement in filteredMovements" :key="movement.id">
                <td>{{ formatDate(movement.created_at) }}</td>
                <td>{{ movement.type }}</td>
                <td>{{ movement.warehouse.name }}</td>
                <td class="number">{{ movement.quantity }}</td>
                <td>{{ movement.note ?? '-' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </template>
  </section>
</template>
