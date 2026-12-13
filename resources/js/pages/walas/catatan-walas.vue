<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Catatan Wali Kelas'
  },
})
</script>

<template>
  <CatatanMassalTabel jenis="catatan_walas" judul="Catatan Wali Kelas" />
</template>
