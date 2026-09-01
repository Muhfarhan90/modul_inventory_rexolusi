<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { storeToRefs } from 'pinia'

import { ApiError, type WarehouseStock } from '../composables/useInventory'
import { useInventoryStore } from '../stores/inventory'

const store = useInventoryStore()
const { products } = storeToRefs(store)
const loading = ref(true)
const submitting = ref(false)
const loadError = ref('')
const submitError = ref('')
const successMessage = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const form = reactive({
  product_id: null as number | null,
  warehouse_id: null as number | null,
  quantity: null as number | null,
  note: '',
})

const warehouses = computed<WarehouseStock[]>(() => {
  const uniqueWarehouses = new Map<number, WarehouseStock>()
  for (const product of products.value) {
    for (const warehouse of product.stocks) {
      uniqueWarehouses.set(warehouse.warehouse_id, warehouse)
    }
  }
  return [...uniqueWarehouses.values()]
})

async function loadProducts() {
  loading.value = true
  try {
    await store.loadProducts()
  } catch (error) {
    loadError.value = error instanceof Error ? error.message : 'Data form tidak dapat dimuat.'
  } finally {
    loading.value = false
  }
}

async function submitForm() {
  submitting.value = true
  submitError.value = ''
  successMessage.value = ''
  fieldErrors.value = {}

  try {
    await store.addStock(form)
    form.quantity = null
    form.note = ''
    successMessage.value = 'Stok masuk berhasil dicatat.'
  } catch (error) {
    if (error instanceof ApiError) fieldErrors.value = error.fields
    else submitError.value = error instanceof Error ? error.message : 'Stok masuk tidak dapat disimpan.'
  } finally {
    submitting.value = false
  }
}

onMounted(loadProducts)
</script>

<template>
  <section class="page">
    <header class="page-header">
      <h1>Stok Masuk</h1>
      <p>Catat barang yang diterima di gudang.</p>
    </header>

    <form class="panel form" novalidate @submit.prevent="submitForm">
      <p v-if="loading" class="loading">Memuat produk dan gudang...</p>
      <p v-else-if="loadError" class="status error">{{ loadError }}</p>

      <template v-else>
        <p v-if="submitError" class="status error">{{ submitError }}</p>
        <p v-if="successMessage" class="status success">{{ successMessage }}</p>

        <div class="field">
          <label for="product">Produk</label>
          <select id="product" v-model.number="form.product_id" :aria-invalid="Boolean(fieldErrors.product_id)">
            <option :value="null">Pilih produk</option>
            <option v-for="product in products" :key="product.id" :value="product.id">{{ product.name }}</option>
          </select>
          <p v-if="fieldErrors.product_id" class="field-error">{{ fieldErrors.product_id[0] }}</p>
        </div>

        <div class="field">
          <label for="warehouse">Gudang</label>
          <select id="warehouse" v-model.number="form.warehouse_id" :aria-invalid="Boolean(fieldErrors.warehouse_id)">
            <option :value="null">Pilih gudang</option>
            <option v-for="warehouse in warehouses" :key="warehouse.warehouse_id" :value="warehouse.warehouse_id">
              {{ warehouse.warehouse_name }}
            </option>
          </select>
          <p v-if="fieldErrors.warehouse_id" class="field-error">{{ fieldErrors.warehouse_id[0] }}</p>
        </div>

        <div class="field">
          <label for="quantity">Jumlah</label>
          <input id="quantity" v-model.number="form.quantity" type="number" min="1" :aria-invalid="Boolean(fieldErrors.quantity)" />
          <p v-if="fieldErrors.quantity" class="field-error">{{ fieldErrors.quantity[0] }}</p>
        </div>

        <div class="field">
          <label for="note">Catatan <span>(opsional)</span></label>
          <textarea id="note" v-model="form.note" rows="3" maxlength="255" :aria-invalid="Boolean(fieldErrors.note)" />
          <p v-if="fieldErrors.note" class="field-error">{{ fieldErrors.note[0] }}</p>
        </div>

        <div class="form-actions">
          <button class="button" :disabled="submitting">
            {{ submitting ? 'Menyimpan...' : 'Simpan stok masuk' }}
          </button>
        </div>
      </template>
    </form>
  </section>
</template>
