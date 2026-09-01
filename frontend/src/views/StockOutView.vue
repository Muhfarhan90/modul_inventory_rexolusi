<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { storeToRefs } from 'pinia'

import { ApiError } from '../composables/useInventory'
import { useInventoryStore } from '../stores/inventory'

const store = useInventoryStore()
const { products } = storeToRefs(store)
const loading = ref(true)
const submitting = ref(false)
const message = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const form = reactive({
  product_id: null as number | null,
  warehouse_id: null as number | null,
  quantity: null as number | null,
  note: '',
})

const selectedProduct = computed(() => store.productById(form.product_id ?? 0))
const warehouses = computed(() => selectedProduct.value?.stocks ?? [])

watch(
  () => form.product_id,
  () => {
    form.warehouse_id = null
  },
)

async function loadProducts() {
  try {
    await store.loadProducts()
  } catch (error) {
    message.value = error instanceof Error ? error.message : 'Produk tidak dapat dimuat.'
  } finally {
    loading.value = false
  }
}

async function submitForm() {
  submitting.value = true
  message.value = ''
  fieldErrors.value = {}

  try {
    await store.stockOutOptimistically(form)
    form.quantity = null
    form.note = ''
    message.value = 'Stok keluar berhasil dicatat.'
  } catch (error) {
    if (error instanceof ApiError) fieldErrors.value = error.fields
    else message.value = error instanceof Error ? error.message : 'Stok keluar tidak dapat disimpan.'
  } finally {
    submitting.value = false
  }
}

onMounted(loadProducts)
</script>

<template>
  <section class="page">
    <header class="page-header">
      <h1>Stok Keluar</h1>
      <p>Stok di tabel langsung berkurang saat disimpan dan dikembalikan bila API gagal.</p>
    </header>

    <form class="panel form" novalidate @submit.prevent="submitForm">
      <p v-if="loading" class="loading">Memuat produk...</p>

      <template v-else>
        <p v-if="message" class="status" :class="{ error: !message.includes('berhasil'), success: message.includes('berhasil') }">{{ message }}</p>

        <div class="field">
          <label for="out-product">Produk</label>
          <select id="out-product" v-model.number="form.product_id" :aria-invalid="Boolean(fieldErrors.product_id)">
            <option :value="null">Pilih produk</option>
            <option v-for="product in products" :key="product.id" :value="product.id">{{ product.name }}</option>
          </select>
          <p v-if="fieldErrors.product_id" class="field-error">{{ fieldErrors.product_id[0] }}</p>
        </div>

        <div class="field">
          <label for="out-warehouse">Gudang asal</label>
          <select id="out-warehouse" v-model.number="form.warehouse_id" :aria-invalid="Boolean(fieldErrors.warehouse_id)">
            <option :value="null">Pilih gudang</option>
            <option v-for="warehouse in warehouses" :key="warehouse.warehouse_id" :value="warehouse.warehouse_id">
              {{ warehouse.warehouse_name }} (stok: {{ warehouse.current_stock }})
            </option>
          </select>
          <p v-if="fieldErrors.warehouse_id" class="field-error">{{ fieldErrors.warehouse_id[0] }}</p>
        </div>

        <div class="field">
          <label for="out-quantity">Jumlah</label>
          <input id="out-quantity" v-model.number="form.quantity" type="number" min="1" :aria-invalid="Boolean(fieldErrors.quantity)" />
          <p v-if="fieldErrors.quantity" class="field-error">{{ fieldErrors.quantity[0] }}</p>
        </div>

        <div class="field">
          <label for="out-note">Catatan <span>(opsional)</span></label>
          <textarea id="out-note" v-model="form.note" rows="3" maxlength="255" :aria-invalid="Boolean(fieldErrors.note)" />
          <p v-if="fieldErrors.note" class="field-error">{{ fieldErrors.note[0] }}</p>
        </div>

        <div class="form-actions">
          <button class="button" :disabled="submitting">
            {{ submitting ? 'Menyimpan...' : 'Simpan stok keluar' }}
          </button>
        </div>
      </template>
    </form>
  </section>
</template>
