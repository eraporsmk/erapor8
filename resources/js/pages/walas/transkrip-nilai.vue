<script setup>
// Wali Kelas → Transkrip Nilai: PDF transkrip (per siswa / ZIP satu kelas) untuk rombel yang ia walikan saja.
// Isi halaman: components/TranskripNilaiHalaman.vue mode walas (rombel dicari server dari akun yang login).
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Transkrip Nilai',
  },
})
</script>

<template>
  <TranskripNilaiHalaman walas />
</template>
