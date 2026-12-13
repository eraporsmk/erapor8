<script setup>
import PesertaDidik from '@/views/referensi/PesertaDidik.vue';
definePage({
  meta: {
    action: 'read',
    subject: 'Ref_Siswa',
    title: 'Peserta Didik Aktif',
  },
})
// Setelah foto ZIP terpasang, tabel dimuat ulang supaya avatar baru langsung tampil.
const muatUlang = ref(0)
</script>
<template>
  <FotoSiswaPanel v-if="$can('read', 'Administrator')" @diperbarui="muatUlang++" />
  <PesertaDidik :key="muatUlang" :status="'aktif'" :title-card="'Peserta Didik Aktif'" />
</template>
