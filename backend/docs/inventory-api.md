# Dokumentasi Modul Inventory API

Dokumen ini menjelaskan struktur, alasan setiap bagian kode, query database, dan pertimbangan performa pada modul inventory yang ada saat ini. Penjelasan hanya mencakup kode yang benar-benar digunakan di project.

## 1. Struktur folder

```text
app/
├── Http/
│   ├── Controllers/Api/
│   │   ├── ProductController.php
│   │   └── StockController.php
│   ├── Requests/
│   │   ├── ProductListRequest.php
│   │   ├── StockReportRequest.php
│   │   ├── StockSummaryRequest.php
│   │   ├── StoreStockRequest.php
│   │   └── TransferStockRequest.php
│   └── Resources/
│       ├── ProductStockResource.php
│       ├── ProductSummaryResource.php
│       └── StockMovementResource.php
├── Models/
│   ├── Product.php
│   ├── StockLedger.php
│   └── Warehouse.php
└── Services/
    └── InventoryService.php

database/
├── migrations/
│   ├── create_products_table.php
│   ├── create_warehouses_table.php
│   └── create_stock_ledgers_table.php
│   └── add_min_stock_to_products_table.php
└── seeders/
    └── DatabaseSeeder.php
```

Pemisahan tanggung jawabnya adalah sebagai berikut:

| Bagian | Tanggung jawab |
|---|---|
| Migration | Membuat struktur tabel database. |
| Model | Mewakili tabel dan relasi Eloquent. |
| Seeder | Mengisi data awal/dummy. |
| Form Request | Memvalidasi data HTTP dari client. |
| Controller | Menerima request dan mengembalikan response API. |
| Service | Menyimpan aturan bisnis inventory dan transaksi database. |
| API Resource | Mengubah model menjadi struktur JSON yang konsisten. |

### Alur arsitektur request

```text
Client HTTP
  -> Route
  -> FormRequest (validasi format input)
  -> Controller (HTTP request/response)
  -> InventoryService (aturan stok dan transaksi)
  -> Model Eloquent
  -> PostgreSQL
  -> API Resource
  -> JSON response
```

Pemisahan ini dipakai karena setiap lapisan memiliki satu tugas jelas:

- **FormRequest** menolak input yang bentuknya salah sebelum controller dijalankan.
- **Controller** tidak menghitung stok; ia hanya menerjemahkan HTTP ke pemanggilan service dan JSON.
- **InventoryService** menyimpan aturan bisnis: stok tidak boleh minus dan transfer harus atomik.
- **Model** menangani tabel/relasi, sedangkan **Resource** menentukan JSON yang dilihat client.

Contoh alur `POST /api/stock/out`: input divalidasi oleh `StoreStockRequest`, controller memanggil `InventoryService::stockOut()`, service mengunci gudang dan menghitung stok, lalu satu ledger `out` disimpan atau error `422` dikembalikan.

### Cara membaca sintaks PHP dan Laravel yang dipakai

| Sintaks | Arti dan alasan penggunaan | Contoh di project |
|---|---|---|
| `namespace App\...;` | Menentukan alamat class agar nama class tidak bertabrakan. | `namespace App\Services;` |
| `use Nama\Class;` | Mengimpor class sehingga dapat ditulis pendek di file tersebut. | `use App\Models\StockLedger;` |
| `class X extends Y` | Membuat class `X` mewarisi kemampuan bawaan dari `Y`. | `StoreStockRequest extends FormRequest` agar Laravel menjalankan validasi otomatis. |
| `public`, `protected`, `private` | Tingkat akses: `public` dapat dipanggil Laravel, `protected` hanya class/keturunan, `private` hanya class itu sendiri. | `private function movementResponse()` tidak dapat dipanggil route. |
| `function nama(): Tipe` | Mendefinisikan method dan tipe nilai kembali. | `currentStock(...): int` selalu menghasilkan angka bulat. |
| `Class::method()` | Memanggil method static/facade Laravel. | `Route::get()`, `StockLedger::create()`, `DB::transaction()`. |
| `$object->method()` | Memanggil method/properti pada object. | `$request->validated()` dan `$movement->load()`. |
| `[]` dan `=>` | Membuat array; `=>` memasangkan key dengan value. | `['type' => 'in']`. |
| `...$data` | Menyalin semua isi array ke array baru. | Menyalin input valid lalu menimpa `type`. |
| `??` | Memakai nilai di kiri, atau nilai cadangan bila nilainya `null`. | `$data['note'] ?? 'Transfer antar gudang'`. |
| `function () use ($data)` | Closure/anonymous function; `use` membawa variabel luar ke dalam closure transaksi. | Isi `DB::transaction()`. |
| `->method()->method()` | *Method chaining*: setiap method mengembalikan object query yang sama/lanjutan. | `query()->where()->paginate()`. |

Tanda `:` pada array (`'type' => 'in'`) bukan sintaks khusus Laravel; itu key-value PHP. Sementara `: int`, `: array`, dan `: StockLedger` setelah tanda kurung method adalah type nilai kembali.

## 2. Struktur database

### 2.1 Tabel `products`

File: `database/migrations/2026_08_31_085903_create_products_table.php`

```php
$table->id();
$table->string('name');
$table->string('sku')->unique();
$table->string('unit');
$table->timestamps();
```

Penjelasan sintaks:

- `$table->id()` membuat primary key auto-increment bernama `id`.
- `$table->string('name')` menyimpan nama produk.
- `->unique()` membuat SKU tidak boleh sama untuk dua produk.
- `$table->string('unit')` menyimpan satuan, misalnya `pcs`, `kg`, atau `liter`. Ini bukan jumlah stok.
- `$table->timestamps()` menambah `created_at` dan `updated_at`.

Migration tambahan `add_min_stock_to_products_table` menambahkan:

```php
$table->unsignedInteger('min_stock')->default(0);
```

`min_stock` menyimpan batas stok minimum milik produk. Nilai `0` berarti produk tidak akan dianggap low stock selama stoknya tidak negatif.

Setiap file migration memakai pola berikut:

```php
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            // definisi kolom
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
```

`return new class extends Migration` membuat migration anonim yang dapat dijalankan Laravel. `up()` dipanggil saat `php artisan migrate`; `down()` dipanggil saat rollback. `: void` berarti method tidak mengembalikan nilai. `Schema::create()` menerima closure `function (Blueprint $table)` supaya `$table` dapat dipakai untuk menambah kolom. `dropIfExists()` aman dipakai karena tidak error bila tabel memang sudah tidak ada.

### 2.2 Tabel `warehouses`

File: `database/migrations/2026_08_31_090118_create_warehouses_table.php`

```php
$table->id();
$table->string('name');
$table->string('location');
$table->timestamps();
```

Tabel ini menyimpan data gudang. Contoh data seeder adalah Gudang Surabaya dan Gudang Sidoarjo.

### 2.3 Tabel `stock_ledgers`

File: `database/migrations/2026_08_31_090201_create_stock_ledgers_table.php`

```php
$table->foreignId('product_id')->constrained('products')->restrictOnDelete();
$table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
$table->enum('type', ['in', 'out', 'transfer']);
$table->integer('quantity');
$table->unsignedBigInteger('reference_id')->nullable();
$table->string('note')->nullable();
```

Penjelasan:

- `foreignId(...)->constrained('products')` membuat kolom `product_id` dan foreign key ke tabel `products`.
- `foreignId(...)->constrained('warehouses')` membuat kolom `warehouse_id` dan foreign key ke tabel `warehouses`.
- `restrictOnDelete()` mencegah product atau warehouse dihapus saat masih memiliki riwayat ledger. Hal ini melindungi histori inventory.
- `enum('type', [...])` membatasi tipe movement hanya menjadi `in`, `out`, atau `transfer`.
- `quantity` menyimpan perubahan stok. Untuk API transfer, nilai negatif berarti stok keluar dari gudang asal, sedangkan nilai positif berarti stok masuk ke gudang tujuan.
- `reference_id` menghubungkan beberapa ledger dalam satu transaksi bisnis, khususnya dua baris transfer.
- `note` menyimpan keterangan tambahan.

> Tidak ada kolom `destination_warehouse_id` pada tabel. Field tersebut hanya ada sebagai input endpoint transfer agar API tahu gudang tujuan. Data akhirnya tetap disimpan pada dua baris yang masing-masing memiliki `warehouse_id`.

## 3. Model Eloquent dan relasi

### 3.1 `Product`

```php
protected $fillable = ['name', 'sku', 'unit'];

public function stockLedgers(): HasMany
{
    return $this->hasMany(StockLedger::class);
}
```

- `$fillable` adalah daftar kolom yang boleh diisi melalui `Product::create([...])`.
- `hasMany(StockLedger::class)` berarti satu produk dapat memiliki banyak riwayat movement.
- `: HasMany` adalah *return type*: method ini harus mengembalikan relasi `HasMany`. Ini membantu IDE dan menjaga maksud method tetap jelas.

### 3.2 `Warehouse`

```php
protected $fillable = ['name', 'location'];

public function stockLedgers()
{
    return $this->hasMany(StockLedger::class);
}
```

Satu gudang juga dapat memiliki banyak movement.

### 3.3 `StockLedger`

```php
public function product(): BelongsTo
{
    return $this->belongsTo(Product::class);
}

public function warehouse(): BelongsTo
{
    return $this->belongsTo(Warehouse::class);
}
```

- `belongsTo(Product::class)` berarti satu ledger dimiliki satu produk.
- `belongsTo(Warehouse::class)` berarti satu ledger terjadi di satu gudang.
- `Product::class` dan `Warehouse::class` menghasilkan nama class secara aman saat namespace berubah, sehingga lebih baik daripada menulis string nama class.

## 4. Seeder

File: `database/seeders/DatabaseSeeder.php`

Seeder membuat:

- 3 produk: Keyboard Mechanical, Mouse Wireless, Monitor LED 24 Inch.
- 2 gudang: Surabaya dan Sidoarjo.
- 10 movement.

### 4.1 Array produk dan `foreach`

```php
$productData = [
    'keyboard' => ['name' => 'Keyboard Mechanical', 'sku' => 'KB-001', 'unit' => 'pcs'],
    // ...
];

$products = [];

foreach ($productData as $key => $product) {
    $products[$key] = Product::create($product);
}
```

`$productData` hanya menyimpan array data awal, sedangkan `$products` menyimpan model hasil `Product::create()`. Pemisahan nama variabel ini penting: data awal tetap array, sedangkan data yang sudah tersimpan dapat diakses sebagai object. Karena itu ID produk dapat digunakan dengan:

```php
$products['keyboard']->id
```

Pola yang sama digunakan untuk gudang.

Sintaks `foreach ($productData as $key => $product)` berarti setiap data diproses satu per satu. `$key` berisi `keyboard`, `mouse`, atau `monitor`; `$product` berisi array data produk. Baris `$products[$key] = ...` menyimpan hasil sesuai key yang sama, sehingga `$products['keyboard']` mudah dipakai saat membuat movement tanpa menghafal ID database.

Method seeder menggunakan `run(): void`; Laravel memanggilnya ketika `php artisan db:seed` atau `php artisan migrate --seed` dijalankan. Trait `use WithoutModelEvents;` menonaktifkan event model ketika seeding berlangsung. Pada project ini belum ada event model, tetapi trait tersebut adalah bawaan file seeder Laravel dan tidak menambah logika inventory.

### 4.2 Array movement

```php
$movements = [
    [
        'product_id' => $products['keyboard']->id,
        'warehouse_id' => $warehouses['surabaya']->id,
        'type' => 'in',
        'quantity' => 100,
        'reference_id' => 1001,
        'note' => 'Stok awal keyboard',
    ],
];

foreach ($movements as $movement) {
    StockLedger::create($movement);
}
```

`StockLedger::create($movement)` membuat satu baris pada tabel `stock_ledgers` untuk setiap item array.

Data transfer seeder memakai dua baris bertipe `transfer`: quantity negatif pada gudang asal dan positif pada gudang tujuan. Keduanya memakai `reference_id` sama agar konsisten dengan endpoint transfer.

Jalankan seeder setelah database PostgreSQL dibuat:

```bash
php artisan migrate --seed
```

## 5. Route API

File: `routes/api.php`

```php
Route::get('products', [ProductController::class, 'index']);
Route::post('stock/in', [StockController::class, 'stockIn']);
Route::post('stock/out', [StockController::class, 'stockOut']);
Route::post('stock/transfer', [StockController::class, 'transfer']);
Route::get('stock/report', [StockController::class, 'report']);
Route::get('stock/summary', [StockController::class, 'summary']);
```

Route di `api.php` otomatis diberi prefix `/api` oleh Laravel.

| Method | URL | Controller method | Fungsi |
|---|---|---|---|
| GET | `/api/products` | `ProductController@index` | Daftar produk dan stok per gudang. |
| POST | `/api/stock/in` | `StockController@stockIn` | Tambah stok. |
| POST | `/api/stock/out` | `StockController@stockOut` | Kurangi stok jika tersedia. |
| POST | `/api/stock/transfer` | `StockController@transfer` | Transfer atomik antar gudang. |
| GET | `/api/stock/report` | `StockController@report` | Saldo dan riwayat product pada gudang tertentu. |
| GET | `/api/stock/summary` | `StockController@summary` | Total stok semua gudang per produk. |

Sintaks `[ProductController::class, 'index']` berarti Laravel akan memanggil method `index()` pada class `ProductController`. `Route::get()` hanya menerima HTTP GET, sedangkan `Route::post()` hanya menerima HTTP POST; pembatasan ini mencegah endpoint dipanggil dengan method yang salah.

## 6. Form Request dan validasi

Lima file request dipakai:

| File | Digunakan oleh | Validasi utama |
|---|---|---|
| `StoreStockRequest` | `stock/in` dan `stock/out` | product, gudang, quantity. |
| `TransferStockRequest` | `stock/transfer` | produk, asal, tujuan, quantity. |
| `StockReportRequest` | `stock/report` | product dan gudang. |
| `ProductListRequest` | `products` | filter gudang opsional. |
| `StockSummaryRequest` | `stock/summary` | filter `low_stock` opsional. |

Contoh aturan:

```php
'product_id' => ['required', 'integer', 'exists:products,id'],
'quantity' => ['required', 'integer', 'min:1'],
```

Artinya:

- `required`: wajib dikirim.
- `integer`: harus angka bulat.
- `exists:products,id`: ID harus ada pada tabel `products` kolom `id`.
- `min:1`: nilai minimal adalah 1.

Khusus transfer:

```php
'destination_warehouse_id' => [
    'required',
    'integer',
    'exists:warehouses,id',
    'different:source_warehouse_id',
],
```

Rule `different:source_warehouse_id` mencegah gudang asal dan tujuan sama.

### Format error validasi

Setiap request langsung menggunakan `FormRequest` bawaan Laravel. Jika data tidak sesuai `rules()`, Laravel menghentikan request dan mengembalikan HTTP `422 Unprocessable Entity` berisi daftar `errors`. Tidak diperlukan class `ApiFormRequest` atau override `failedValidation()` untuk tugas ini.

Contoh request yang tidak mengirim `quantity` akan menghasilkan respons standar Laravel seperti berikut (teks `message` dapat mengikuti bahasa aplikasi):

```json
{
  "message": "The quantity field is required.",
  "errors": {
    "quantity": ["The quantity field is required."]
  }
}
```

`FormRequest` dipakai sebagai parameter controller, misalnya `stockIn(StoreStockRequest $request)`. Laravel lalu menjalankan `rules()` otomatis. `$request->validated()` hanya mengembalikan field yang lolos rule; ini mencegah field tambahan dari client ikut diteruskan ke service.

Tidak ada method `authorize()` karena modul ini belum memiliki autentikasi/role. Dalam kondisi itu `FormRequest` mengizinkan request. Jika kelak ada user dan hak akses gudang, tambahkan `authorize(): bool` di request atau gunakan middleware/policy.

## 7. Controller

### 7.1 `ProductController`

```php
public function index(): AnonymousResourceCollection
{
    $products = Product::query()
        ->with(['stockLedgers' => function (HasMany $query) {
            $query
                ->selectRaw('... SUM(...) as current_stock')
                ->groupBy('product_id', 'warehouse_id')
                ->with('warehouse:id,name,location');
        }])
        ->paginate(10);

    return ProductStockResource::collection($products)->additional([...]);
}
```

Query ini tepat berada di `ProductController` karena hanya dipakai oleh endpoint daftar produk dan tidak mengandung aturan perubahan stok atau transaksi. `InventoryService` tetap dipakai untuk operasi yang memiliki aturan bisnis: stock out, transfer, perhitungan stok, dan report.

#### Penjelasan Eloquent query per baris

- `$products = ...` menyimpan hasil akhir query. Setelah `paginate(10)`, nilainya adalah paginator, bukan array biasa.
- `Product::query()` membuat Eloquent query builder untuk model `Product`. Pada titik ini SQL belum dieksekusi; builder baru menyusun instruksi query.
- `->with(['stockLedgers' => ...])` meminta Laravel melakukan *eager loading* relasi `stockLedgers` untuk seluruh produk halaman aktif. Tujuannya menghindari query ledger satu kali untuk setiap produk.
- `function (HasMany $query)` adalah closure yang menerima query relasi `stockLedgers`. `HasMany` dipakai karena `Product` memiliki banyak ledger.
- `->selectRaw(...)` memilih kolom agregat. `selectRaw` diperlukan karena ekspresi `SUM(CASE WHEN ...)` adalah SQL agregasi yang lebih tepat dijalankan PostgreSQL daripada loop PHP.
- `MIN(id) as id` memberi hasil grup sebuah key `id`, karena Eloquent perlu key saat membentuk object relasi dari hasil agregasi.
- `SUM(CASE...) as current_stock` menerjemahkan tiap movement menjadi perubahan stok: `in` positif, `out` dibalik menjadi negatif, dan `transfer` sudah memiliki tanda negatif/positif dari service.
- `->groupBy('product_id', 'warehouse_id')` menjadikan satu baris hasil untuk setiap pasangan produk dan gudang. Tanpa `groupBy`, saldo semua gudang suatu produk akan tercampur.
- `->with('warehouse:id,name,location')` melakukan eager loading gudang untuk hasil ledger. Penulisan setelah titik dua membatasi kolom gudang yang diambil hanya pada `id`, `name`, dan `location`.
- `->paginate(10)` mengeksekusi query, membatasi 10 produk per halaman, dan menambahkan informasi total/link pagination.
- `ProductStockResource::collection($products)` mengubah paginator model menjadi JSON. Resource tidak menimbulkan query baru karena ledger dan warehouse telah dimuat dengan `with()`.

#### Query dan performa `GET /api/products`

Secara konsep Laravel menjalankan query berikut: hitung total produk untuk pagination, ambil 10 produk pada halaman aktif, ambil saldo ledger agregat untuk produk tersebut, lalu ambil gudang yang terlibat. SQL aktual bisa sedikit berbeda karena Laravel memakai parameter binding, tetapi inti query agregatnya adalah:

```sql
SELECT MIN(id) AS id, product_id, warehouse_id,
       SUM(CASE
           WHEN type = 'in' THEN quantity
           WHEN type = 'out' THEN -quantity
           WHEN type = 'transfer' THEN quantity
           ELSE 0
       END) AS current_stock
FROM stock_ledgers
WHERE product_id IN (1, 2, 3)
GROUP BY product_id, warehouse_id;
```

Tanpa agregasi database, aplikasi perlu mengambil semua ledger ke PHP lalu menjumlahkannya dengan loop. Cara sekarang lebih baik karena PostgreSQL mengirim satu baris saldo per kombinasi produk-gudang, bukan seluruh riwayat movement. Ini juga menghindari query gudang berulang untuk setiap produk (*N+1 query*).

Perkiraan pola query per endpoint adalah sebagai berikut. Jumlah persis dapat berbeda menurut halaman dan driver, tetapi tabel ini menunjukkan pekerjaan utama database.

| Endpoint | Query utama | Alasan performa |
|---|---:|---|
| `GET /products` | sekitar 4 | Pagination produk, saldo ledger teragregasi, dan gudang dimuat per kelompok; bukan per produk. |
| `POST /stock/in` | 1 `INSERT` | Tidak perlu cek saldo karena stok bertambah. |
| `POST /stock/out` | 1 lock + 1 `SUM` + 1 `INSERT` | Cek saldo dilakukan setelah lock agar data benar saat request bersamaan. |
| `POST /stock/transfer` | 1 lock + 1 `SUM` + 2 `INSERT` | Dua insert berada dalam satu transaksi. |
| `GET /stock/report` | sekitar 5 | Satu `SUM` untuk saldo, lalu pagination ledger dan eager loading produk/gudang. |

Lock pada implementasi saat ini berada di row gudang. Ini sederhana dan aman untuk tugas ini, tetapi semua pengeluaran pada gudang yang sama akan antre meskipun produknya berbeda. Jika aplikasi kelak memiliki transaksi sangat padat, desain dapat ditingkatkan dengan tabel saldo per produk-gudang yang dapat dikunci secara lebih spesifik. Belum perlu ditambahkan sekarang karena itu menambah tabel dan aturan sinkronisasi baru.

### 7.2 Dependency injection pada `StockController`

```php
public function __construct(private InventoryService $inventoryService) {}
```

Laravel otomatis membuat `InventoryService` dan menyuntikkannya ke `StockController`. Properti `$inventoryService` kemudian dipakai untuk memanggil aturan inventory.

`private InventoryService $inventoryService` adalah *constructor property promotion*: PHP membuat properti `private` dan mengisinya dari parameter constructor dalam satu sintaks. `private` mencegah service itu dipakai dari luar controller secara langsung.

### 7.3 Error dari service

```php
try {
    $movement = $this->inventoryService->stockOut($request->validated());
} catch (ValidationException $exception) {
    return response()->json([
        'success' => false,
        'message' => 'Validasi gagal.',
        'errors' => $exception->errors(),
    ], 422);
}
```

Service melakukan pemeriksaan bisnis. Jika stok kurang, service melempar `ValidationException`. Controller menangkap exception tersebut dan mengubahnya menjadi JSON API. Tidak ada handler tambahan pada `bootstrap/app.php`.

### 7.4 Helper response movement

```php
private function movementResponse($movement, string $message): JsonResponse
```

Method private ini hanya mengurangi pengulangan respons sukses untuk endpoint `stock/in` dan `stock/out`. `private` berarti method hanya dapat dipanggil dari dalam `StockController`.

Relasi `product` dan `warehouse` sudah dimuat oleh service sebelum model dikembalikan. Hal ini diperlukan karena `StockMovementResource` membaca `$this->product` dan `$this->warehouse`. `->response()->setStatusCode(201)` mengubah resource menjadi HTTP response dan menetapkan `201 Created`, status yang tepat untuk data baru.

## 8. InventoryService

File: `app/Services/InventoryService.php`

Service adalah tempat aturan bisnis, transaksi, perhitungan stok, dan query report. Query daftar produk tetap di controller karena bersifat query baca khusus endpoint tersebut.

### 8.1 Stock masuk

```php
public function stockIn(array $data): StockLedger
{
    return StockLedger::create([...$data, 'type' => 'in'])
        ->load(['product', 'warehouse']);
}
```

- `array $data` berarti parameter harus berupa array.
- `: StockLedger` berarti method mengembalikan model `StockLedger`.
- `...$data` adalah *array spread*: semua isi `$data` disalin ke array baru.
- `'type' => 'in'` dipaksakan oleh service, sehingga client tidak bisa mengirim tipe lain ke endpoint stock in.

`StockLedger::create()` menggunakan `$fillable` pada model sebagai perlindungan *mass assignment*: hanya kolom ledger yang memang diizinkan yang dapat disimpan dari array tersebut.

`->load(['product', 'warehouse'])` ada di service agar controller tidak melakukan query. Model yang diterima resource sudah memiliki dua relasi yang dibutuhkan.

### 8.2 Menghitung stok saat ini

```php
public function currentStock(int $productId, int $warehouseId): int
```

Method ini menjumlahkan ledger untuk satu produk dan satu gudang:

```sql
SUM(
    CASE
        WHEN type = 'in' THEN quantity
        WHEN type = 'out' THEN -quantity
        WHEN type = 'transfer' THEN quantity
        ELSE 0
    END
)
```

Maknanya:

- `in` menambah stok.
- `out` mengurangi stok.
- `transfer` memakai quantity bertanda: negatif untuk asal dan positif untuk tujuan.

`COALESCE(..., 0)` memastikan hasil tetap `0` jika belum ada ledger.

Query yang setara dengan method ini adalah:

```sql
SELECT COALESCE(SUM(CASE
    WHEN type = 'in' THEN quantity
    WHEN type = 'out' THEN -quantity
    WHEN type = 'transfer' THEN quantity
    ELSE 0
END), 0) AS current_stock
FROM stock_ledgers
WHERE product_id = 1 AND warehouse_id = 1;
```

`where()` menyaring ledger berdasarkan produk dan gudang. `value('current_stock')` mengambil satu nilai hasil agregat, bukan semua baris. Cast `(int)` mengubah hasil database menjadi integer PHP secara konsisten.

### 8.3 Stock keluar

```php
return DB::transaction(function () use ($data): StockLedger {
    Warehouse::query()->whereKey($data['warehouse_id'])->lockForUpdate()->firstOrFail();

    if ($data['quantity'] > $this->currentStock(...)) {
        throw ValidationException::withMessages([
            'quantity' => ['Jumlah stok keluar melebihi stok tersedia.'],
        ]);
    }

    return StockLedger::create([...$data, 'type' => 'out']);
});
```

- `DB::transaction(...)` menjalankan isi closure sebagai satu transaksi database.
- `function () use ($data)` membuat closure dapat memakai variabel `$data` dari luar closure.
- `lockForUpdate()` mengunci row gudang selama transaksi sehingga dua request stock out tidak memeriksa saldo yang sama pada waktu bersamaan.
- Jika stok tidak cukup, `ValidationException::withMessages()` menghentikan proses dan transaksi dibatalkan.

Saat ada dua request keluar pada gudang sama, request pertama memegang lock hingga ledger tersimpan atau transaksi gagal. Request kedua menunggu, lalu menghitung ulang saldo setelah request pertama selesai. Karena itu stok tidak dapat menjadi minus akibat dua request bersamaan.

Setelah transaksi selesai, service menjalankan `->load(['product', 'warehouse'])` pada ledger yang baru dibuat. Query relasi tersebut dilakukan setelah lock dilepas agar durasi lock tetap singkat.

### 8.4 Transfer antar gudang

Transfer juga menggunakan `DB::transaction()`.

Input contoh:

```json
{
  "product_id": 1,
  "source_warehouse_id": 1,
  "destination_warehouse_id": 2,
  "quantity": 10,
  "reference_id": 3001,
  "note": "Transfer Surabaya ke Sidoarjo"
}
```

Service mengunci kedua gudang dengan urutan ID agar proses transfer bersamaan lebih aman:

```php
->whereIn('id', [$data['source_warehouse_id'], $data['destination_warehouse_id']])
->orderBy('id')
->lockForUpdate()
```

Kemudian service membuat dua ledger berikut:

| Gudang | type | quantity | reference_id |
|---|---|---:|---:|
| Asal | `transfer` | `-10` | `3001` |
| Tujuan | `transfer` | `10` | `3001` |

Kedua ledger sukses bersama-sama atau batal bersama-sama. Itulah arti atomik pada transfer.

`whereIn()` memilih dua gudang sekaligus. `orderBy('id')` membuat semua transfer mengunci gudang dengan urutan sama; ini mengurangi risiko *deadlock* ketika ada transfer Surabaya-ke-Sidoarjo dan Sidoarjo-ke-Surabaya pada waktu bersamaan. `get()` benar-benar menjalankan query penguncian sebelum saldo diperiksa.

Jika `reference_id` tidak dikirim, service membuat angka acak dengan:

```php
random_int(1, PHP_INT_MAX)
```

Nilai itu dipakai pada kedua ledger transfer yang sama.

Tanda negatif `-$data['quantity']` hanya dipakai pada ledger asal. Pada ledger tujuan tidak diberi minus, sehingga jumlahnya positif. Dengan konvensi ini method `currentStock()` cukup menjumlahkan quantity untuk tipe `transfer`.

Setelah transaksi commit, service memuat relasi produk dan gudang pada kedua ledger. Controller kemudian hanya meneruskan dua model tersebut ke resource, tanpa query tambahan di controller.

### 8.5 Report

```php
public function report(array $data): array
```

Method ini mengembalikan array berisi dua nilai:

```php
[
    'current_stock' => 70,
    'movements' => $collectionMovement,
]
```

`movements` mengambil semua riwayat yang cocok dengan `product_id` dan `warehouse_id`, kemudian diurutkan dari yang terbaru menggunakan `latest()`.

`with(['product', 'warehouse'])` memuat dua relasi untuk seluruh halaman hasil, jadi resource tidak membuat query tambahan per movement. `paginate(10)` membatasi riwayat menjadi 10 baris per halaman; ini penting jika ledger bertambah banyak.

## 9. API Resource

### 9.1 `ProductStockResource`

Resource ini menerima ledger yang sudah diagregasi per `warehouse_id` oleh query controller:

```php
$this->stockLedgers
    ->map(function ($stock) { ... })
    ->values();
```

- `map(...)` mengubah hasil agregat menjadi data gudang dan `current_stock`.
- `values()` mereset index sehingga JSON menjadi array biasa.

Cast `(int) $stock->current_stock` digunakan karena `SUM()` PostgreSQL dapat dikembalikan sebagai string oleh driver database. API tetap mengirim angka JSON, bukan string seperti `"70"`.

Contoh hasil `GET /api/products`:

```json
{
  "data": [
    {
      "id": 1,
      "name": "Keyboard Mechanical",
      "sku": "KB-001",
      "unit": "pcs",
      "stocks": [
        {
          "warehouse_id": 1,
          "warehouse_name": "Gudang Surabaya",
          "location": "Surabaya",
          "current_stock": 70
        }
      ]
    }
  ],
  "success": true,
  "message": "Daftar produk berhasil diambil."
}
```

### 9.2 `StockMovementResource`

Resource ini membentuk satu riwayat movement. Ia menampilkan data dasar ledger, ringkasan produk, ringkasan gudang, dan waktu dibuat:

```json
{
  "id": 1,
  "type": "in",
  "quantity": 100,
  "reference_id": 1001,
  "note": "Stok awal keyboard",
  "product": { "id": 1, "name": "Keyboard Mechanical", "sku": "KB-001" },
  "warehouse": { "id": 1, "name": "Gudang Surabaya", "location": "Surabaya" },
  "created_at": "..."
}
```

## 10. Contoh request endpoint

### Stock masuk

```http
POST /api/stock/in
Content-Type: application/json

{
  "product_id": 1,
  "warehouse_id": 1,
  "quantity": 10,
  "reference_id": 5001,
  "note": "Pembelian supplier"
}
```

### Stock keluar

```http
POST /api/stock/out
Content-Type: application/json

{
  "product_id": 1,
  "warehouse_id": 1,
  "quantity": 2,
  "reference_id": 5002,
  "note": "Penjualan"
}
```

### Transfer

```http
POST /api/stock/transfer
Content-Type: application/json

{
  "product_id": 1,
  "source_warehouse_id": 1,
  "destination_warehouse_id": 2,
  "quantity": 10,
  "note": "Transfer Surabaya ke Sidoarjo"
}
```

### Report

```http
GET /api/stock/report?product_id=1&warehouse_id=1
```

Response report berisi `data` sebagai riwayat pada halaman aktif, `summary.current_stock` sebagai saldo terbaru, serta `links` dan `meta` pagination dari Laravel.

## 11. Format respons

Respons sukses menggunakan pola:

```json
{
  "data": {},
  "success": true,
  "message": "..."
}
```

Respons error validasi menggunakan pola:

```json
{
  "success": false,
  "message": "Validasi gagal.",
  "errors": {
    "quantity": ["Jumlah stok keluar melebihi stok tersedia."]
  }
}
```

Perlu dibedakan dua jenis error berikut:

| Kondisi | Lokasi pemeriksaan | Respons |
|---|---|---|
| Field kosong, ID tidak ada, quantity bukan angka | `FormRequest` | Respons 422 standar Laravel: `message` dan `errors`. |
| Stok tidak cukup untuk keluar/transfer | `InventoryService` | Respons 422 kustom dari `StockController`: `success`, `message`, dan `errors`. |

Pemisahan ini sengaja dipakai: Form Request memeriksa bentuk input, sementara service memeriksa kondisi stok terbaru di dalam transaksi dan lock database.

## 12. Catatan penting

- Database PostgreSQL `modul_inventory_rexolusi` harus dibuat sebelum menjalankan migration/seeder.
- Jangan mengubah `quantity` menjadi unsigned integer karena transfer dari gudang asal perlu menyimpan angka negatif.
- `destination_warehouse_id` adalah parameter request, bukan kolom tabel.
- Dua ledger transfer dengan `reference_id` sama adalah satu transaksi transfer.
- API report menggunakan pagination 10 movement per halaman.
- Untuk jumlah ledger yang sangat besar, tambahkan index gabungan `(product_id, warehouse_id, created_at)`. Index belum ditambahkan karena data tugas hanya 10 ledger; index tambahan akan menambah biaya tulis pada setiap `INSERT`.

## 13. Ringkasan alasan memilih struktur ini

| Keputusan | Alasan |
|---|---|
| Ledger, bukan kolom `current_stock` pada produk | Riwayat masuk, keluar, dan transfer tetap dapat diaudit. Saldo dihitung dari riwayat. |
| Dua baris untuk transfer | Tidak perlu menyimpan `destination_warehouse_id` di tabel; satu baris mengurangi asal dan satu baris menambah tujuan. `reference_id` menyatukan keduanya. |
| `FormRequest` bawaan | Laravel sudah memvalidasi input dan memberi 422; tidak perlu class dasar tambahan. |
| Service layer satu file | Aturan bisnis dipakai bersama dan controller tetap tipis, tanpa membuat interface atau exception class tambahan. |
| `DB::transaction()` dan `lockForUpdate()` | Menjaga stok tidak minus ketika request bersamaan dan membuat transfer all-or-nothing. |
| Eager loading dan agregasi SQL | Menghindari N+1 query dan mengurangi jumlah data ledger yang harus dikirim dari database ke PHP. |
| API Resource | Kolom database internal tidak otomatis terekspos; struktur JSON tetap stabil. |

## 14. Peta seluruh query database

Bagian ini merangkum semua akses database dalam modul, termasuk query yang dibuat otomatis oleh Eloquent dan Form Request. SQL di bawah adalah gambaran PostgreSQL; Laravel memakai parameter binding (`?`) sehingga nilai input tidak digabungkan langsung ke string SQL.

### 14.1 Kapan Eloquent menjalankan query?

Method seperti `query()`, `where()`, `with()`, `groupBy()`, dan `latest()` hanya **menyusun** query. Database baru dihubungi ketika ada method terminal berikut:

| Method terminal | Aksi database |
|---|---|
| `paginate(10)` | Menghitung total lalu mengambil satu halaman data. |
| `get()` | Mengambil banyak baris. |
| `firstOrFail()` | Mengambil satu baris atau melempar error 404. |
| `value('kolom')` | Mengambil satu nilai dari hasil query. |
| `create([...])` | Menjalankan `INSERT`. |
| `load([...])` | Mengambil relasi untuk model yang sudah ada. |

`with()` berbeda dengan `load()`:

- `with()` ditulis **sebelum** query utama berjalan dan memuat relasi untuk seluruh kumpulan model sekaligus (*eager loading*).
- `load()` dipanggil **setelah** satu model dibuat/diambil. Pada endpoint stock in, stock out, dan transfer, ini diperlukan agar resource dapat mengakses product dan warehouse.

### 14.2 Query dari validasi Form Request

Rule berikut membuat Laravel memeriksa database sebelum controller dipanggil:

```php
'product_id' => ['required', 'integer', 'exists:products,id'],
'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
```

Secara konsep, masing-masing menjadi query seperti:

```sql
SELECT EXISTS (SELECT 1 FROM products WHERE id = ?);
SELECT EXISTS (SELECT 1 FROM warehouses WHERE id = ?);
```

Pada transfer, ada tiga pemeriksaan `exists`: product, gudang asal, dan gudang tujuan. Rule `different:source_warehouse_id` hanya membandingkan input di PHP; ia tidak membuat query database.

### 14.3 `GET /api/products`

Query Eloquent berada di `ProductController` karena ini query baca khusus endpoint daftar produk:

```php
Product::query()
    ->with(['stockLedgers' => function (HasMany $query) {
        $query->selectRaw('...')->groupBy(...)->with('warehouse:id,name,location');
    }])
    ->paginate(10);
```

Saat `paginate(10)` dipanggil, pola querynya kira-kira:

```sql
-- 1. Total untuk metadata pagination
SELECT COUNT(*) FROM products;

-- 2. Produk halaman aktif
SELECT * FROM products ORDER BY id ASC LIMIT 10 OFFSET 0;

-- 3. Saldo ledger setiap produk-gudang pada halaman tersebut
SELECT MIN(id) AS id, product_id, warehouse_id,
       SUM(CASE
           WHEN type = 'in' THEN quantity
           WHEN type = 'out' THEN -quantity
           WHEN type = 'transfer' THEN quantity
           ELSE 0
       END) AS current_stock
FROM stock_ledgers
WHERE product_id IN (?, ?, ...)
GROUP BY product_id, warehouse_id;

-- 4. Gudang untuk hasil saldo tadi
SELECT id, name, location
FROM warehouses
WHERE id IN (?, ?, ...);
```

Jadi endpoint ini tidak melakukan query ledger/gudang per produk. Jumlahnya sekitar empat query per halaman, walaupun ada sepuluh produk pada halaman tersebut. Tanpa `with()`, resource yang membaca gudang dapat memicu query berulang (*N+1*).

### 14.4 `POST /api/stock/in`

Setelah dua query `exists` dari validasi, service menyimpan ledger:

```php
StockLedger::create([...$data, 'type' => 'in'])
    ->load(['product', 'warehouse']);
```

Urutannya:

```sql
-- 1. Simpan ledger baru
INSERT INTO stock_ledgers (product_id, warehouse_id, type, quantity, reference_id, note, created_at, updated_at)
VALUES (?, ?, 'in', ?, ?, ?, ?, ?);

-- 2-3. Isi relasi yang diperlukan API Resource
SELECT * FROM products WHERE id = ?;
SELECT * FROM warehouses WHERE id = ?;
```

`load()` bukan bagian perhitungan stok; query ini hanya menyiapkan data `product` dan `warehouse` untuk JSON respons.

### 14.5 `POST /api/stock/out`

Setelah validasi, seluruh query berikut berada dalam `DB::transaction()` hingga `INSERT` selesai:

```sql
-- 1. Mengunci gudang yang dipakai request
SELECT * FROM warehouses WHERE id = ? FOR UPDATE;

-- 2. Menghitung saldo terbaru saat lock masih dipegang
SELECT COALESCE(SUM(CASE
    WHEN type = 'in' THEN quantity
    WHEN type = 'out' THEN -quantity
    WHEN type = 'transfer' THEN quantity
    ELSE 0
END), 0) AS current_stock
FROM stock_ledgers
WHERE product_id = ? AND warehouse_id = ?;

-- 3. Hanya dilakukan jika saldo cukup
INSERT INTO stock_ledgers (...) VALUES (..., 'out', ...);
```

Jika saldo kurang, `ValidationException` dilempar dan transaksi melakukan rollback; `INSERT` tidak terjadi. Setelah commit, `load(['product', 'warehouse'])` menjalankan dua `SELECT` tambahan untuk respons JSON. Menjalankannya setelah commit membuat lock tidak ditahan lebih lama dari yang diperlukan.

### 14.6 `POST /api/stock/transfer`

Transfer juga diawali validasi `exists`, lalu menjalankan:

```sql
-- 1. Kunci dua gudang dengan urutan yang konsisten
SELECT * FROM warehouses
WHERE id IN (?, ?)
ORDER BY id ASC
FOR UPDATE;

-- 2. Hitung saldo produk pada gudang asal
SELECT COALESCE(SUM(CASE ... END), 0) AS current_stock
FROM stock_ledgers
WHERE product_id = ? AND warehouse_id = ?;

-- 3 dan 4. Dua ledger dalam satu transaksi
INSERT INTO stock_ledgers (...) VALUES (..., 'transfer', -?, ...);
INSERT INTO stock_ledgers (...) VALUES (..., 'transfer',  ?, ...);
```

Kedua `INSERT` commit bersama-sama atau rollback bersama-sama. Sesudah commit, service memanggil `load(['product', 'warehouse'])` untuk kedua model ledger. Karena tiap model dimuat terpisah, terdapat sampai empat `SELECT` relasi tambahan; jumlah ini kecil untuk respons transfer yang selalu berisi dua ledger.

### 14.7 `GET /api/stock/report`

Service menjalankan dua kelompok query:

```php
'current_stock' => $this->currentStock(...),
'movements' => StockLedger::query()
    ->with(['product', 'warehouse'])
    ->where('product_id', ...)
    ->where('warehouse_id', ...)
    ->latest()
    ->paginate(10),
```

Urutannya adalah:

```sql
-- 1. Saldo saat ini
SELECT COALESCE(SUM(CASE ... END), 0) AS current_stock
FROM stock_ledgers
WHERE product_id = ? AND warehouse_id = ?;

-- 2. Total riwayat untuk pagination
SELECT COUNT(*) FROM stock_ledgers
WHERE product_id = ? AND warehouse_id = ?;

-- 3. Sepuluh movement terbaru; latest() berarti ORDER BY created_at DESC
SELECT * FROM stock_ledgers
WHERE product_id = ? AND warehouse_id = ?
ORDER BY created_at DESC
LIMIT 10 OFFSET 0;

-- 4-5. Eager loading relasi untuk semua movement pada halaman tersebut
SELECT * FROM products WHERE id IN (?, ...);
SELECT * FROM warehouses WHERE id IN (?, ...);
```

`with(['product', 'warehouse'])` penting di sini: `StockMovementResource` membaca dua relasi tersebut untuk setiap movement. Karena eager loading, jumlah query tetap sekitar lima, bukan bertambah untuk setiap baris riwayat.

### 14.8 Query tulis pada seeder

Seeder memakai `Model::create()` dalam `foreach`, sehingga saat `php artisan migrate --seed` dijalankan, database menerima 15 query `INSERT`: 3 produk, 2 gudang, dan 10 ledger. Seeder tidak memakai query baca untuk mencari ID karena object hasil `create()` langsung menyediakan `$model->id`.

## 15. Multi-warehouse dan low stock

### 15.1 Global scope gudang pada `StockLedger`

`StockLedger` memiliki global scope berikut:

```php
protected static function booted(): void
{
    static::addGlobalScope('warehouse', function (Builder $query): void {
        if (request()->filled('warehouse_id')) {
            $query->where('stock_ledgers.warehouse_id', request()->integer('warehouse_id'));
        }
    });
}
```

`booted()` dijalankan Laravel saat model disiapkan. `addGlobalScope('warehouse', ...)` menambahkan kondisi `WHERE stock_ledgers.warehouse_id = ?` ke setiap query Eloquent `StockLedger`, tetapi hanya jika request membawa `warehouse_id`.

Contoh:

```http
GET /api/products?warehouse_id=1
```

`ProductListRequest` memvalidasi bahwa `warehouse_id` adalah ID gudang yang ada. Setelah itu, query eager loading `stockLedgers` pada `ProductController` otomatis hanya mengambil ledger gudang 1. Respons produk tetap sama, tetapi setiap `stocks` hanya berisi gudang yang dipilih.

Scope ini tidak memengaruhi transfer karena endpoint transfer memakai `source_warehouse_id` dan `destination_warehouse_id`, bukan `warehouse_id`. Scope juga tidak memengaruhi summary karena summary memakai `Product::query()` dengan `LEFT JOIN`, sehingga memang menghitung seluruh gudang.

Jika kelak perlu mengambil semua ledger walaupun request memiliki `warehouse_id`, scope dapat dimatikan secara eksplisit pada query tertentu:

```php
StockLedger::withoutGlobalScope('warehouse')->get();
```

Jangan memakai `withoutGlobalScope()` pada report atau operasi stok tanpa alasan jelas, karena dapat membuat data dari gudang lain ikut terbaca.

### 15.2 Kolom `min_stock`

Migration `add_min_stock_to_products_table` menambahkan:

```php
$table->unsignedInteger('min_stock')->default(0);
```

`unsignedInteger()` dipakai karena batas minimal stok tidak masuk akal bila negatif. `default(0)` membuat produk lama tetap valid setelah migration dan berarti low stock tidak aktif sampai nilai minimum diatur. Kolom ini dimasukkan ke `$fillable` agar dapat diisi ketika produk dibuat atau diperbarui.

Contoh data seeder:

| Produk | Total stok dari seeder | `min_stock` | Low stock? |
|---|---:|---:|---|
| Keyboard Mechanical | 90 | 100 | Ya |
| Mouse Wireless | 65 | 50 | Tidak |
| Monitor LED 24 Inch | 75 | 80 | Ya |

### 15.3 `GET /api/stock/summary`

Route baru:

```php
Route::get('stock/summary', [StockController::class, 'summary']);
```

Endpoint ini mengembalikan satu ringkasan untuk setiap produk dengan total stok dari semua gudang. Filter opsional:

```http
GET /api/stock/summary?low_stock=true
```

`StockSummaryRequest` memvalidasi `low_stock` sebagai boolean. `$request->boolean('low_stock')` mengubah nilai request seperti `true`, `false`, `1`, dan `0` menjadi boolean PHP sebelum dipakai service.

Query summary berada di `InventoryService` karena menghitung konsep inventory lintas gudang:

```php
Product::query()
    ->leftJoin('stock_ledgers', 'products.id', '=', 'stock_ledgers.product_id')
    ->select('products.id', 'products.name', 'products.sku', 'products.unit', 'products.min_stock')
    ->selectRaw('COALESCE(SUM(CASE ... END), 0) as current_stock')
    ->groupBy('products.id', 'products.name', 'products.sku', 'products.unit', 'products.min_stock')
    ->when($lowStock, fn ($query) => $query->havingRaw('... < products.min_stock'))
    ->orderBy('products.name')
    ->get();
```

- `leftJoin()` memastikan produk tanpa ledger tetap muncul dengan saldo `0`; `join()` biasa akan menghilangkan produk tersebut.
- `select()` memilih metadata produk dan `min_stock` yang diperlukan resource.
- `COALESCE(SUM(...), 0)` menghasilkan `0`, bukan `NULL`, untuk produk tanpa ledger.
- `groupBy()` wajib karena `SUM()` adalah agregasi dan PostgreSQL meminta semua kolom biasa pada `select()` ikut dikelompokkan.
- `when($lowStock, ...)` hanya menambahkan `HAVING` ketika query parameter `low_stock=true` dikirim. `HAVING` dipakai, bukan `WHERE`, karena `current_stock` adalah hasil `SUM()`.
- `orderBy('products.name')` membuat urutan respons stabil dan mudah dibaca.

SQL konsepnya:

```sql
SELECT products.id, products.name, products.sku, products.unit, products.min_stock,
       COALESCE(SUM(CASE
           WHEN stock_ledgers.type = 'in' THEN stock_ledgers.quantity
           WHEN stock_ledgers.type = 'out' THEN -stock_ledgers.quantity
           WHEN stock_ledgers.type = 'transfer' THEN stock_ledgers.quantity
           ELSE 0
       END), 0) AS current_stock
FROM products
LEFT JOIN stock_ledgers ON products.id = stock_ledgers.product_id
GROUP BY products.id, products.name, products.sku, products.unit, products.min_stock
HAVING COALESCE(SUM(CASE ... END), 0) < products.min_stock
ORDER BY products.name ASC;
```

Bagian `HAVING` hanya ada jika `low_stock=true`. Tanpa parameter itu, seluruh produk dikembalikan.

`ProductSummaryResource` mengubah hasil menjadi:

```json
{
  "id": 1,
  "name": "Keyboard Mechanical",
  "sku": "KB-001",
  "unit": "pcs",
  "current_stock": 90,
  "min_stock": 100,
  "low_stock": true
}
```

`low_stock` bernilai `true` hanya jika `current_stock < min_stock`; stok yang sama persis dengan minimum belum dianggap low stock.

### 15.4 Feature test transfer

File `tests/Feature/StockTransferTest.php` memakai `RefreshDatabase`, sehingga setiap test memulai database SQLite in-memory yang bersih lalu menjalankan migration. Tiga skenario yang diuji:

| Skenario | Yang diverifikasi |
|---|---|
| Transfer sukses | HTTP `201`, satu ledger transfer `-10` di asal, dan satu ledger `10` di tujuan. |
| Stok asal tidak cukup | HTTP `422`, error pada `quantity`, dan tidak ada ledger transfer baru. |
| Gudang tujuan tidak ditemukan | HTTP `422` dari `TransferStockRequest`, error pada `destination_warehouse_id`. |

Jalankan hanya test tersebut dengan:

```bash
php artisan test tests/Feature/StockTransferTest.php
```
