# Modul Inventory Rexolusi

Project inventory sederhana dengan Laravel sebagai API dan Vue sebagai frontend. Aplikasi ini mencatat stok masuk, stok keluar, serta transfer stok antar gudang.

## Status

- Level 1: selesai
- Level 2: selesai
- Level 3: selesai

Backend dan frontend untuk ketiga level tersebut sudah tersedia.

## Menjalankan project

Yang dibutuhkan: PHP 8.3+, Composer, PostgreSQL, Node.js 22.18+, dan npm.

### Backend

Buat database PostgreSQL, kemudian sesuaikan `DB_DATABASE`, `DB_USERNAME`, dan `DB_PASSWORD` pada `backend/.env`.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Untuk PowerShell, gunakan perintah ini untuk membuat file `.env`:

```powershell
Copy-Item .env.example .env
```

Backend berjalan di `http://127.0.0.1:8000`.

### Frontend

Jalankan di terminal lain:

```bash
cd frontend
npm install
npm run dev
```

Buka alamat Vite yang tampil di terminal, biasanya `http://localhost:5173`.

## Halaman frontend

- `#/` — daftar produk dan total stok.
- `#/products/:id` — detail produk, stok per gudang, dan riwayat movement.
- `#/stock-in` — stok masuk.
- `#/stock-out` — stok keluar.
- `#/stock/transfer` — transfer stok.

## Keputusan teknis

- Stok disimpan sebagai **ledger**, supaya setiap perubahan stok punya riwayat.
- Transfer membuat dua ledger dalam satu transaksi: keluar dari gudang asal dan masuk ke gudang tujuan.
- Laravel memakai validasi request, transaksi database, dan lock gudang agar stok tidak minus saat ada request bersamaan.
- Semua request frontend ada di `useInventory()`, jadi view tidak perlu menulis `fetch` sendiri-sendiri.
- Pinia menyimpan produk dan riwayat yang dipakai bersama oleh beberapa halaman.
- Stok keluar memakai optimistic UI agar angka stok langsung berubah, lalu dikembalikan jika API gagal.
- Filter riwayat memakai `computed()`, sehingga perubahan filter tidak perlu memanggil API lagi.

## Pemeriksaan

```bash
cd backend
php artisan test
```

```bash
cd frontend
npm run build
```

## Jika dikembangkan lagi

- Tambahkan endpoint daftar gudang agar gudang tanpa riwayat stok tetap muncul di form.
- Tambahkan pagination atau infinite scroll untuk riwayat yang besar.
- Tambahkan login dan pembatasan akses per gudang.
- Tambahkan pengujian frontend untuk store dan optimistic UI.
- Tambahkan dashboard low stock dan notifikasi.

## Dokumentasi rinci

- [Dokumentasi API backend](backend/docs/inventory-api.md)
- [Dokumentasi frontend](frontend/docs/inventory-frontend.md)
