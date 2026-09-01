# Dokumentasi Frontend Modul Inventory

Dokumen ini menjelaskan frontend Vue yang benar-benar dipakai pada modul inventory: struktur folder, alur data, halaman, komunikasi API, Pinia, validasi, dan optimistic UI. API backend dijelaskan lebih lengkap pada `../../backend/docs/inventory-api.md`.

## 1. Teknologi

| Teknologi | Fungsi |
|---|---|
| Vue 3 | Membuat antarmuka dengan komponen `.vue`. |
| TypeScript | Menentukan bentuk data produk, gudang, dan movement agar kesalahan lebih cepat terdeteksi. |
| Vue Router | Menampilkan halaman berdasarkan URL hash. |
| Pinia | Menyimpan state produk dan stok yang dipakai lintas halaman. |
| Vite | Menjalankan development server dan build produksi. |

Tidak ada library HTTP tambahan. Frontend memakai `fetch` bawaan browser agar kode tetap sederhana.

## 2. Struktur folder

```text
src/
├── assets/
│   ├── base.css                    # Warna tema dan aturan CSS dasar
│   └── main.css                    # Layout, tabel, form, dan status UI
├── composables/
│   └── useInventory.ts             # Satu-satunya tempat pemanggilan API
├── router/
│   └── index.ts                    # Daftar URL halaman
├── stores/
│   └── inventory.ts                # State dan action Pinia
├── views/
│   ├── ProductListView.vue         # Daftar produk dan total stok
│   ├── ProductDetailView.vue       # Stok per gudang dan riwayat
│   ├── StockInView.vue             # Form stok masuk
│   ├── StockOutView.vue            # Form stok keluar optimistic UI
│   └── TransferStockView.vue       # Form transfer antar gudang
├── App.vue                         # Header dan navigasi utama
└── main.ts                         # Membuat aplikasi, Router, dan Pinia
```

Tanggung jawab setiap lapisan dibuat terpisah:

| Bagian | Tanggung jawab |
|---|---|
| View | Menampilkan data, menerima input, dan menampilkan loading/error. |
| Store | Menyimpan state bersama serta menjalankan aturan UI seperti validasi transfer dan rollback stok. |
| Composable | Mengirim HTTP request, membaca JSON, dan mengubah error API menjadi `ApiError`. |
| Router | Memilih view berdasarkan URL. |

## 3. Alur data

```text
Pengguna
  -> View Vue
  -> action Pinia
  -> useInventory()
  -> fetch()
  -> Laravel API
  -> JSON response atau error 422
  -> Pinia / View
  -> tampilan diperbarui
```

View tidak memanggil `fetch()` secara langsung. Dengan demikian, alamat API dan penanganan error tidak disalin ke setiap halaman.

Contoh alur stok masuk:

```text
StockInView
  -> store.addStock(form)
  -> api.stockIn(form)
  -> POST /api/stock/in
  -> store.loadProducts()
  -> tabel produk dan stok memakai data terbaru
```

## 4. Menjalankan aplikasi

Jalankan backend Laravel terlebih dahulu pada `http://127.0.0.1:8000`, lalu dari folder `frontend` jalankan:

```bash
npm install
npm run dev
```

Vite meneruskan request yang diawali `/api` ke Laravel melalui konfigurasi proxy berikut:

```ts
server: {
  proxy: {
    '/api': {
      target: 'http://127.0.0.1:8000',
      changeOrigin: true,
    },
  },
}
```

Secara bawaan `useInventory()` memakai `/api`. Untuk API pada alamat lain, buat file `.env.local` di folder `frontend`:

```env
VITE_API_BASE_URL=http://localhost:8000/api
```

`VITE_` diperlukan karena hanya environment variable dengan awalan itu yang dapat dibaca oleh Vite di browser.

Perintah lain:

```bash
npm run type-check  # Memeriksa TypeScript dan template Vue.
npm run build       # Type-check lalu membuat build produksi di dist/.
npm run preview     # Menjalankan hasil build secara lokal.
```

## 5. Router dan halaman

Router memakai `createWebHashHistory()`. URL memakai tanda `#`, misalnya `http://localhost:5173/#/stock-in`. Hash dipakai agar development server tidak perlu konfigurasi fallback server untuk setiap route.

| URL | View | Fungsi |
|---|---|---|
| `#/` | `ProductListView` | Daftar semua produk dan total stok seluruh gudang. |
| `#/products/:id` | `ProductDetailView` | Detail satu produk, stok per gudang, dan riwayat movement. |
| `#/stock-in` | `StockInView` | Menambah stok pada produk dan gudang yang dipilih. |
| `#/stock-out` | `StockOutView` | Mengurangi stok dengan optimistic UI. |
| `#/stock/transfer` | `TransferStockView` | Memindahkan stok dari satu gudang ke gudang lain. |

`App.vue` hanya berisi header, link navigasi, skip link untuk keyboard, dan `<RouterView />`. `<RouterView />` adalah tempat Vue Router merender halaman aktif.

## 6. Composable `useInventory()`

File: `src/composables/useInventory.ts`

Composable ini menjadi satu-satunya sumber komunikasi HTTP. Fungsi `request<T>()` melakukan tiga hal:

1. Menggabungkan `VITE_API_BASE_URL` dengan path endpoint.
2. Mengirim request dengan header `Accept: application/json`.
3. Mengembalikan JSON sukses atau melempar `ApiError` bila status HTTP bukan 2xx.

```ts
if (!response.ok) {
  throw new ApiError(error.message ?? 'Permintaan gagal.', error.errors)
}
```

`ApiError` membawa dua informasi: `message` untuk error umum dan `fields` untuk error per field dari respons Laravel 422.

### 6.1 Bentuk data utama

```ts
interface Product {
  id: number
  name: string
  sku: string
  unit: string
  stocks: WarehouseStock[]
}

interface WarehouseStock {
  warehouse_id: number
  warehouse_name: string
  location: string
  current_stock: number
}
```

Satu `Product` dapat memiliki banyak `WarehouseStock`. Karena itu, daftar produk dapat menghitung total semua gudang, sedangkan halaman detail menampilkannya satu per satu.

`StockMovement` berisi tipe `in`, `out`, atau `transfer`, jumlah, gudang, catatan, dan waktu dibuat. Field `note` dapat bernilai `null` karena catatan bersifat opsional di backend.

### 6.2 Endpoint yang dipakai frontend

| Fungsi composable | Method dan endpoint | Pemakai |
|---|---|---|
| `getProducts()` | `GET /api/products?page=n` | Semua form, daftar, dan detail produk. |
| `getProductMovements(product)` | `GET /api/stock/report?...&page=n` | Detail produk. |
| `stockIn(data)` | `POST /api/stock/in` | Form stok masuk. |
| `stockOut(data)` | `POST /api/stock/out` | Form stok keluar. |
| `transfer(data)` | `POST /api/stock/transfer` | Form transfer. |

Endpoint produk dan report backend memakai pagination. `getProducts()` mengambil semua halaman produk. `getProductMovements()` meminta report untuk setiap gudang produk, mengambil seluruh halamannya, menggabungkan hasilnya, lalu mengurutkan data terbaru lebih dahulu. Jadi UI detail tidak berhenti pada 10 movement pertama.

## 7. Pinia store

File: `src/stores/inventory.ts`

Pinia didaftarkan sekali pada `main.ts`:

```ts
createApp(App).use(createPinia()).use(router).mount('#app')
```

Store bernama `inventory` mempunyai state berikut:

```ts
state: () => ({
  products: [] as Product[],
  movements: {} as Record<number, StockMovement[]>,
})
```

- `products` adalah daftar produk beserta saldo per gudang.
- `movements` memakai ID produk sebagai key. Contoh `movements[3]` berarti riwayat produk ID 3.

### 7.1 Getters

| Getter | Arti |
|---|---|
| `productById(id)` | Mengambil satu produk dari state. |
| `stockAt(productId, warehouseId)` | Mengambil stok sebuah produk di satu gudang. |

Getters dipakai agar pencarian produk/stok tidak ditulis ulang di banyak view.

### 7.2 Actions

| Action | Fungsi |
|---|---|
| `loadProducts()` | Mengisi ulang `products` dari API. |
| `loadMovements(productId)` | Mengambil dan menyimpan riwayat produk. |
| `addStock(data)` | Menambah stok, kemudian memperbarui produk. |
| `transferStock(data)` | Memvalidasi transfer, mengirim API, lalu memperbarui produk. |
| `stockOutOptimistically(data)` | Mengurangi stok di UI, mengirim API, dan rollback bila gagal. |
| `validateTransfer(data)` | Mengembalikan pesan error kosong atau pesan validasi client-side. |

Store menyimpan aturan yang digunakan lebih dari satu view, sementara markup form tetap berada pada masing-masing view.

## 8. Form, validasi, dan error API

Ketiga form memiliki field produk, gudang, jumlah, dan **catatan opsional** (`note`). Catatan dibatasi 255 karakter dengan `maxlength="255"`, sesuai rule Laravel.

| Halaman | Validasi client-side | Validasi backend yang tetap dipakai |
|---|---|---|
| Stok masuk | Input HTML: jumlah minimal 1. | Produk, gudang, jumlah, dan panjang catatan. |
| Stok keluar | Stok lokal harus cukup sebelum UI dikurangi. | Stok terbaru tetap dicek dalam transaksi Laravel. |
| Transfer | Field wajib, stok asal cukup, dan gudang asal ≠ tujuan. | Seluruh validasi request dan stok terbaru dalam transaksi Laravel. |

Contoh error respons Laravel:

```json
{
  "message": "Validasi gagal.",
  "errors": {
    "quantity": ["Jumlah stok keluar melebihi stok tersedia."]
  }
}
```

View menangkap `ApiError`, lalu menaruh `error.fields` ke `fieldErrors`. Template menampilkan `fieldErrors.quantity[0]` tepat di bawah input quantity. Karena itu pengguna tidak hanya menerima alert umum.

`aria-invalid` juga bernilai `true` pada input yang punya error, sehingga pembaca layar mendapat informasi bahwa field tersebut tidak valid.

## 9. Optimistic UI pada stok keluar

Optimistic UI berarti tampilan diubah lebih dulu agar terasa cepat, lalu perubahan itu dibatalkan jika server menolak request.

Alur `stockOutOptimistically()`:

```text
1. Pastikan produk, gudang, dan jumlah ada.
2. Ambil stok asal dari state.
3. Tolak jika stok tidak cukup.
4. Kurangi current_stock di state segera.
5. Kirim POST /api/stock/out.
6. Jika API gagal, tambah kembali current_stock yang tadi dikurangi.
```

Bagian rollback adalah:

```ts
try {
  await api.stockOut(data)
} catch (error) {
  stock.current_stock += data.quantity
  throw error
}
```

Validasi frontend mempercepat feedback, tetapi bukan pengganti backend. Backend tetap menjadi sumber kebenaran karena stok bisa berubah oleh request pengguna lain pada waktu yang sama.

## 10. Detail produk dan filter riwayat

`ProductDetailView.vue` membaca ID dari URL dengan:

```ts
const productId = computed(() => Number(route.params.id))
```

Ketika ID berubah, `watch(productId, loadDetail, { immediate: true })` langsung mengambil detail. `immediate: true` berarti data juga dimuat saat halaman pertama kali dibuka.

Filter riwayat tidak mengirim request baru. Semua riwayat sudah ada di state, lalu `computed()` menghasilkan daftar yang sesuai:

```ts
const filteredMovements = computed(() => {
  if (filter.value === 'all') return productMovements.value
  return productMovements.value.filter((movement) => movement.type === filter.value)
})
```

Karena `computed()` bergantung pada `filter`, tabel berubah seketika saat pilihan `in`, `out`, atau `transfer` diganti.

## 11. Sintaks Vue yang dipakai

| Sintaks | Arti | Contoh penggunaan |
|---|---|---|
| `<script setup>` | Cara ringkas menulis logika satu komponen Vue. Semua variabel di dalamnya dapat dipakai template. | Semua file view. |
| `ref(nilai)` | State sederhana yang dibaca/diubah lewat `.value` di script. | `const loading = ref(true)`. |
| `reactive({...})` | Object state reaktif; properti dapat diubah langsung. | Object `form`. |
| `computed(() => ...)` | Nilai turunan yang dihitung ulang saat dependensinya berubah. | `filteredMovements`. |
| `onMounted(fn)` | Menjalankan fungsi setelah komponen tampil. | Memuat produk pada form. |
| `watch(sumber, fn)` | Menjalankan fungsi saat nilai sumber berubah. | Mereset gudang ketika produk diganti. |
| `v-model` | Menghubungkan nilai input dengan state. | `v-model.number="form.quantity"`. |
| `v-if` / `v-else` | Menampilkan elemen berdasarkan kondisi. | Loading, error, dan data. |
| `v-for` | Membuat elemen untuk setiap item array. | Opsi produk dan baris tabel. |
| `@submit.prevent` | Menangani submit dan mencegah reload halaman HTML biasa. | Semua form. |

Modifier `.number` pada `v-model.number` mengubah nilai select/input menjadi number. Ini penting karena ID dan quantity backend harus berupa integer, bukan string.

## 12. Loading, tema, dan aksesibilitas

- Setiap halaman menampilkan loading ketika request awal atau submit sedang berjalan.
- Tombol submit dinonaktifkan ketika `submitting` bernilai `true`, sehingga request ganda tidak mudah terkirim.
- Tema memakai warna hitam dan oranye melalui CSS variable di `assets/base.css`.
- Tabel memakai pembungkus horizontal agar tetap dapat dibaca di layar kecil.
- Navigasi menyediakan skip link dan fokus keyboard dengan warna oranye.
- Status loading memakai `role="status"`; error utama memakai `role="alert"`.

## 13. Batasan saat ini

Backend belum menyediakan endpoint daftar seluruh gudang. Karena itu, dropdown gudang dibentuk dari `products[].stocks`, yaitu gudang yang sudah memiliki ledger untuk produk terkait.

Konsekuensinya:

- Gudang yang belum mempunyai ledger tidak muncul sebagai tujuan transfer atau pilihan stok masuk.
- Jika aplikasi perlu menambah stok pertama kali pada gudang kosong, backend perlu menambahkan endpoint seperti `GET /api/warehouses`. Setelah itu frontend cukup menambahkan fungsi API dan mengganti sumber dropdown.

Tidak ada caching permanen atau pagination UI khusus. Composable mengambil seluruh halaman karena volume data modul latihan masih kecil. Bila movement sudah sangat banyak, backend sebaiknya menyediakan endpoint riwayat produk lintas gudang dan frontend menampilkan pagination atau infinite scroll.

## 14. Ringkasan keputusan

| Keputusan | Alasan |
|---|---|
| Semua API di `useInventory()` | View tetap fokus pada tampilan dan tidak menduplikasi `fetch`. |
| Satu Pinia store | State inventory masih kecil dan seluruh operasinya saling berhubungan. |
| `fetch` bawaan | Tidak perlu dependency HTTP tambahan untuk lima endpoint sederhana. |
| Hash router | Development dan hosting statis lebih sederhana. |
| Filter dengan `computed()` | Filter terasa realtime tanpa request tambahan. |
| Optimistic UI hanya stok keluar | Perubahan tunggal mudah di-rollback; transfer langsung memuat ulang produk setelah sukses. |
| Validasi frontend + backend | Frontend memberi feedback cepat, backend melindungi data terbaru dan aturan bisnis. |
