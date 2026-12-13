<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Tanda Tangan',
  },
})
</script>

<template>
  <VCard>
    <VCardItem class="pb-2">
      <VCardTitle>Tanda Tangan Wali Kelas</VCardTitle>
      <VCardSubtitle>
        Tanda tangan ini otomatis tampil di rapor (Lampiran & Catatan) yang dicetak untuk kelas Anda.
      </VCardSubtitle>
    </VCardItem>
    <VDivider />
    <VCardText>
      <TtdGuruEditor />
    </VCardText>
  </VCard>
</template>
