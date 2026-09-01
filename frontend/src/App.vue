<script setup lang="ts">
import { RouterLink, RouterView } from 'vue-router'
</script>

<template>
  <div class="app-shell">
    <a class="skip-link" href="#main-content">Lewati navigasi</a>

    <header class="app-header">
      <RouterLink class="brand" to="/">Rexolusi Inventory</RouterLink>

      <nav aria-label="Navigasi utama">
        <RouterLink to="/">Daftar produk</RouterLink>
        <RouterLink to="/stock-in">Stok masuk</RouterLink>
        <RouterLink to="/stock-out">Stok keluar</RouterLink>
        <RouterLink to="/stock/transfer">Transfer</RouterLink>
      </nav>
    </header>

    <main id="main-content">
      <RouterView />
    </main>
  </div>
</template>
