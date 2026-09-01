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
  source_warehouse_id: null as number | null,
  destination_warehouse_id: null as number | null,
  quantity: null as number | null,
  note: '',
})

const selectedProduct = computed(() => store.productById(form.product_id ?? 0))
const warehouses = computed(() => selectedProduct.value?.stocks ?? [])
const clientError = computed(() => store.validateTransfer(form))

watch(
  () => form.product_id,
  () => {
    form.source_warehouse_id = null
    form.destination_warehouse_id = null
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
  message.value = ''
  fieldErrors.value = {}

  if (clientError.value) {
    message.value = clientError.value
    return
  }

  submitting.value = true

  try {
    await store.transferStock(form)
    form.quantity = null
    form.note = ''
    message.value = 'Transfer stok berhasil dicatat.'
  } catch (error) {
    if (error instanceof ApiError) fieldErrors.value = error.fields
    else message.value = error instanceof Error ? error.message : 'Transfer tidak dapat disimpan.'
  } finally {
    submitting.value = false
  }
}

onMounted(loadProducts)
</script>

<template>
  <section class="page">
    <header class="page-header">
      <h1>Transfer Stok</h1>
      <p>Pindahkan stok antar gudang dengan validasi sebelum data dikirim.</p>
    </header>

    <form class="panel form" novalidate @submit.prevent="submitForm">
      <p v-if="loading" class="loading">Memuat produk...</p>

      <template v-else>
        <p v-if="message" class="status" :class="{ error: !message.includes('berhasil'), success: message.includes('berhasil') }">{{ message }}</p>

        <div class="field">
          <label for="transfer-product">Produk</label>
          <select id="transfer-product" v-model.number="form.product_id" :aria-invalid="Boolean(fieldErrors.product_id)">
            <option :value="null">Pilih produk</option>
            <option v-for="product in products" :key="product.id" :value="product.id">{{ product.name }}</option>
          </select>
          <p v-if="fieldErrors.product_id" class="field-error">{{ fieldErrors.product_id[0] }}</p>
        </div>

        <div class="field">
          <label for="source">Gudang asal</label>
          <select id="source" v-model.number="form.source_warehouse_id" :aria-invalid="Boolean(fieldErrors.source_warehouse_id)">
            <option :value="null">Pilih gudang asal</option>
            <option v-for="warehouse in warehouses" :key="warehouse.warehouse_id" :value="warehouse.warehouse_id">
              {{ warehouse.warehouse_name }} (stok: {{ warehouse.current_stock }})
            </option>
          </select>
          <p v-if="fieldErrors.source_warehouse_id" class="field-error">{{ fieldErrors.source_warehouse_id[0] }}</p>
        </div>

        <div class="field">
          <label for="destination">Gudang tujuan</label>
          <select id="destination" v-model.number="form.destination_warehouse_id" :aria-invalid="Boolean(fieldErrors.destination_warehouse_id)">
            <option :value="null">Pilih gudang tujuan</option>
            <option v-for="warehouse in warehouses" :key="warehouse.warehouse_id" :value="warehouse.warehouse_id">
              {{ warehouse.warehouse_name }}
            </option>
          </select>
          <p v-if="fieldErrors.destination_warehouse_id" class="field-error">{{ fieldErrors.destination_warehouse_id[0] }}</p>
        </div>

        <div class="field">
          <label for="transfer-quantity">Jumlah</label>
          <input id="transfer-quantity" v-model.number="form.quantity" type="number" min="1" :aria-invalid="Boolean(fieldErrors.quantity)" />
          <p v-if="fieldErrors.quantity" class="field-error">{{ fieldErrors.quantity[0] }}</p>
        </div>

        <div class="field">
          <label for="transfer-note">Catatan <span>(opsional)</span></label>
          <textarea id="transfer-note" v-model="form.note" rows="3" maxlength="255" :aria-invalid="Boolean(fieldErrors.note)" />
          <p v-if="fieldErrors.note" class="field-error">{{ fieldErrors.note[0] }}</p>
        </div>

        <p v-if="clientError && form.product_id" class="field-error">{{ clientError }}</p>

        <div class="form-actions">
          <button class="button" :disabled="submitting">
            {{ submitting ? 'Menyimpan...' : 'Transfer stok' }}
          </button>
        </div>
      </template>
    </form>
  </section>
</template>
