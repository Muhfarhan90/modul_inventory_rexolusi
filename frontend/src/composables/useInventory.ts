export type MovementType = 'in' | 'out' | 'transfer'

export interface WarehouseStock {
  warehouse_id: number
  warehouse_name: string
  location: string
  current_stock: number
}

export interface Product {
  id: number
  name: string
  sku: string
  unit: string
  stocks: WarehouseStock[]
}

export interface StockMovement {
  id: number
  type: MovementType
  quantity: number
  reference_id: number | null
  note: string | null
  warehouse: {
    id: number
    name: string
    location: string
  }
  created_at: string
}

export interface StockInput {
  product_id: number | null
  warehouse_id: number | null
  quantity: number | null
  note?: string
}

export interface TransferInput {
  product_id: number | null
  source_warehouse_id: number | null
  destination_warehouse_id: number | null
  quantity: number | null
  note?: string
}

interface ProductsResponse {
  data: Product[]
  meta: { last_page: number }
}

interface MovementsResponse {
  data: StockMovement[]
  meta: { last_page: number }
}

interface ErrorResponse {
  message?: string
  errors?: Record<string, string[]>
}

export class ApiError extends Error {
  constructor(
    message: string,
    readonly fields: Record<string, string[]> = {},
  ) {
    super(message)
  }
}

const apiUrl = (import.meta.env.VITE_API_BASE_URL ?? '/api').replace(/\/$/, '')

async function request<T>(path: string, options?: RequestInit): Promise<T> {
  const response = await fetch(`${apiUrl}${path}`, {
    ...options,
    headers: {
      Accept: 'application/json',
      ...options?.headers,
    },
  })

  const data = await response.json()

  if (!response.ok) {
    const error = data as ErrorResponse
    throw new ApiError(error.message ?? 'Permintaan gagal.', error.errors)
  }

  return data as T
}

export function useInventory() {
  async function getProducts(): Promise<Product[]> {
    const products: Product[] = []
    let page = 1
    let lastPage = 1

    while (page <= lastPage) {
      const response = await request<ProductsResponse>(`/products?page=${page}`)
      products.push(...response.data)
      lastPage = response.meta.last_page
      page += 1
    }

    return products
  }

  async function getProductMovements(product: Product): Promise<StockMovement[]> {
    const reports = await Promise.all(product.stocks.map((stock) => getWarehouseMovements(product.id, stock.warehouse_id)))

    return reports
      .flat()
      .sort((first, second) => new Date(second.created_at).getTime() - new Date(first.created_at).getTime())
  }

  async function getWarehouseMovements(productId: number, warehouseId: number): Promise<StockMovement[]> {
    const movements: StockMovement[] = []
    let page = 1
    let lastPage = 1

    while (page <= lastPage) {
      const report = await request<MovementsResponse>(
        `/stock/report?product_id=${productId}&warehouse_id=${warehouseId}&page=${page}`,
      )
      movements.push(...report.data)
      lastPage = report.meta.last_page
      page += 1
    }

    return movements
  }

  function stockIn(data: StockInput) {
    return request('/stock/in', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    })
  }

  function stockOut(data: StockInput) {
    return request('/stock/out', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    })
  }

  function transfer(data: TransferInput) {
    return request('/stock/transfer', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(data),
    })
  }

  return { getProducts, getProductMovements, stockIn, stockOut, transfer }
}
