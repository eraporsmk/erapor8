<script setup>
/**
 * Admin: daftar tanda tangan seluruh wali kelas periode aktif + ukuran/posisinya,
 * dan atur (unggah/ubah/hapus) atas nama wali kelas lewat dialog TtdGuruEditor.
 */
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Tanda Tangan Wali Kelas',
  },
})

const loading = ref(true)
const items = ref([])
const tampilDiRapor = ref(true)
const cari = ref('')
const pilihan = ref(null) // baris yang sedang diatur
const dialog = ref(false)
const gagal = ref('')

const headers = [
  { title: 'Rombel', key: 'rombel', width: '12%' },
  { title: 'Wali Kelas', key: 'nama' },
  { title: 'Tanda Tangan', key: 'ttd', sortable: false, align: 'center', width: '22%' },
  { title: 'Ukuran / Posisi', key: 'posisi', sortable: false, width: '22%' },
  { title: 'Aksi', key: 'aksi', sortable: false, align: 'center', width: '10%' },
]

const muat = async () => {
  loading.value = true
  gagal.value = ''
  try {
    const data = await $api('/ttd-guru/semua')
    items.value = data.data
    tampilDiRapor.value = data.tampil_di_rapor
  } catch (error) {
    gagal.value = error?.data?.text || 'Data tidak dapat dimuat.'
  } finally {
    loading.value = false
  }
}
onMounted(muat)

const jumlahAda = computed(() => items.value.filter(i => i.ttd).length)
const tampil = computed(() => {
  const q = cari.value.trim().toLowerCase()
  if (!q) return items.value
  return items.value.filter(i => `${i.rombel} ${i.nama} ${i.nip}`.toLowerCase().includes(q))
})
const geser = n => (n > 0 ? `+${n}` : `${n}`)
const atur = item => {
  pilihan.value = item
  dialog.value = true
}
// Satu guru bisa menjadi wali beberapa rombel: perbarui semua barisnya.
const berubah = ttd => {
  items.value.forEach(i => {
    if (i.guru_id === pilihan.value?.guru_id) i.ttd = ttd
  })
}
</script>

<template>
  <VCard>
    <VCardItem class="pb-2">
      <VCardTitle>Tanda Tangan Wali Kelas</VCardTitle>
      <VCardSubtitle>
        {{ jumlahAda }} dari {{ items.length }} rombel sudah memiliki tanda tangan wali kelas.
      </VCardSubtitle>
    </VCardItem>
    <VCardText class="pb-2">
      <VAlert v-if="!tampilDiRapor" type="warning" variant="tonal" density="compact" class="mb-4">
        Tanda tangan wali kelas sedang <strong>tidak ditampilkan</strong> di rapor. Aktifkan di
        <RouterLink :to="{ name: 'pengaturan-umum' }">Pengaturan → Umum → Tanda Tangan</RouterLink>.
      </VAlert>
      <VAlert v-if="gagal" type="error" variant="tonal" density="compact" class="mb-4">{{ gagal }}</VAlert>
      <VRow>
        <VCol cols="12" md="4">
          <AppTextField v-model="cari" placeholder="Cari rombel / nama wali kelas" prepend-inner-icon="tabler-search" clearable />
        </VCol>
      </VRow>
    </VCardText>
    <VDataTable :headers="headers" :items="tampil" :loading="loading" :items-per-page="25" class="text-no-wrap"
      no-data-text="Belum ada rombel dengan wali kelas di periode aktif">
      <template #item.nama="{ item }">
        <div class="font-weight-medium">{{ item.nama || '-' }}</div>
        <div class="text-caption text-medium-emphasis">NIP. {{ item.nip || '-' }}</div>
      </template>
      <template #item.ttd="{ item }">
        <div v-if="item.ttd" class="ttd-kecil">
          <img :src="item.ttd.url" alt="Tanda tangan">
        </div>
        <VChip v-else size="small" color="secondary" variant="tonal">Belum ada</VChip>
      </template>
      <template #item.posisi="{ item }">
        <template v-if="item.ttd">
          <div class="text-body-2">Tinggi {{ item.ttd.tinggi }} mm</div>
          <div class="text-caption text-medium-emphasis">
            Geser X {{ geser(item.ttd.geser_x) }} mm · Y {{ geser(item.ttd.geser_y) }} mm
          </div>
        </template>
        <span v-else class="text-disabled">-</span>
      </template>
      <template #item.aksi="{ item }">
        <VBtn size="small" variant="tonal" :color="item.ttd ? 'primary' : 'success'"
          :prepend-icon="item.ttd ? 'tabler-adjustments' : 'tabler-upload'" @click="atur(item)">
          {{ item.ttd ? 'Atur' : 'Unggah' }}
        </VBtn>
      </template>
    </VDataTable>
  </VCard>

  <VDialog v-model="dialog" max-width="1000" scrollable>
    <DialogCloseBtn @click="dialog = false" />
    <VCard v-if="pilihan">
      <VCardItem class="pb-2">
        <VCardTitle>Tanda Tangan {{ pilihan.nama }}</VCardTitle>
        <VCardSubtitle>Wali kelas {{ pilihan.rombel }}</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VCardText>
        <TtdGuruEditor :guru-id="pilihan.guru_id" @berubah="berubah" />
      </VCardText>
    </VCard>
  </VDialog>
</template>

<style scoped>
.ttd-kecil {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 130px;
  height: 44px;
  padding: 2px 6px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  background: #fff;
}

.ttd-kecil img {
  max-width: 100%;
  max-height: 38px;
  object-fit: contain;
}
</style>
