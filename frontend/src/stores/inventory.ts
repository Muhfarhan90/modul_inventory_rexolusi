import { defineStore } from 'pinia'

import {
  type Product,
  type StockInput,
  type StockMovement,
  type TransferInput,
  useInventory,
} from '../composables/useInventory'

const api = useInventory()

export const useInventoryStore = defineStore('inventory', {
  state: () => ({
    products: [] as Product[],
    movements: {} as Record<number, StockMovement[]>,
  }),

  getters: {
    productById: (state) => (id: number) => state.products.find((product) => product.id === id),

    stockAt: (state) => (productId: number, warehouseId: number) => {
      const product = state.products.find((item) => item.id === productId)
      return product?.stocks.find((stock) => stock.warehouse_id === warehouseId)
    },
  },

  actions: {
    async loadProducts() {
      this.products = await api.getProducts()
    },

    async loadMovements(productId: number) {
      const product = this.productById(productId)

      if (!product) throw new Error('Produk tidak ditemukan.')

      this.movements[productId] = await api.getProductMovements(product)
    },

    async addStock(data: StockInput) {
      await api.stockIn(data)
      await this.loadProducts()
    },

    async transferStock(data: TransferInput) {
      const validationMessage = this.validateTransfer(data)

      if (validationMessage) throw new Error(validationMessage)

      await api.transfer(data)
      await this.loadProducts()
    },

    async stockOutOptimistically(data: StockInput) {
      if (!data.product_id || !data.warehouse_id || !data.quantity) {
        throw new Error('Produk, gudang, dan jumlah wajib diisi.')
      }

      const stock = this.stockAt(data.product_id, data.warehouse_id)

      if (!stock || stock.current_stock < data.quantity) {
        throw new Error('Stok gudang tidak mencukupi.')
      }

      stock.current_stock -= data.quantity

      try {
        await api.stockOut(data)
      } catch (error) {
        stock.current_stock += data.quantity
        throw error
      }
    },

    validateTransfer(data: TransferInput) {
      if (!data.product_id || !data.source_warehouse_id || !data.destination_warehouse_id || !data.quantity) {
        return 'Produk, gudang asal, gudang tujuan, dan jumlah wajib diisi.'
      }

      if (data.source_warehouse_id === data.destination_warehouse_id) {
        return 'Gudang asal dan gudang tujuan harus berbeda.'
      }

      const stock = this.stockAt(data.product_id, data.source_warehouse_id)

      if (!stock || stock.current_stock < data.quantity) {
        return 'Stok gudang asal tidak mencukupi.'
      }

      return ''
    },
  },
})
