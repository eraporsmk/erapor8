<script setup>
// Admin: Cetak Rapor kelas mana pun — pilih rombel, isinya sama dengan halaman Wali Kelas (walas/cetak-rapor),
// termasuk unduh semua PDF jadi ZIP. Isi tabel: components/CetakRaporTabel.vue.
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Cetak Rapor Kelas',
  },
})
const form = ref({
  rombongan_belajar_id: null,
  semester_id: $semester.semester_id,
  sekolah_id: $user.sekolah_id,
  merdeka: false,
  rapor_pts: false,
  is_ppa: false,
  is_new_ppa: true,
})
const arrayData = ref({
  rombel: [],
  siswa: [],
})
const loading = ref({
  rombel: false,
  body: false,
})
const ambil = data => $api('/monitoring/get-data', {
  method: 'POST',
  body: { ...form.value, data },
})
const namaRombel = computed(() => arrayData.value.rombel.find(r => r.rombongan_belajar_id === form.value.rombongan_belajar_id)?.nama || '')

onMounted(async () => {
  loading.value.rombel = true
  try {
    // Tanpa tingkat = semua rombel reguler sekolah di semester aktif.
    arrayData.value.rombel = await ambil('rombel')
  } catch (error) {
    console.error(error)
  } finally {
    loading.value.rombel = false
  }
})
const changeRombel = async val => {
  arrayData.value.siswa = []
  if (!val) return
  loading.value.body = true
  try {
    const getData = await ambil('siswa')
    form.value.merdeka = getData.merdeka
    form.value.rapor_pts = getData.rapor_pts
    form.value.is_ppa = getData.is_ppa
    form.value.is_new_ppa = getData.is_new_ppa
    arrayData.value.siswa = getData.data_siswa
  } catch (error) {
    console.error(error)
  } finally {
    loading.value.body = false
  }
}
</script>
<template>
  <VCard>
    <VCardItem class="pb-4">
      <VCardTitle>Cetak Rapor Kelas</VCardTitle>
    </VCardItem>
    <VDivider />
    <VCardText>
      <VRow no-gutters>
        <VCol cols="12" md="3" class="d-flex align-center">
          <label class="v-label text-body-2 text-high-emphasis" for="rombongan_belajar_id">Rombongan Belajar</label>
        </VCol>
        <VCol cols="12" md="9">
          <AppAutocomplete id="rombongan_belajar_id" v-model="form.rombongan_belajar_id"
            placeholder="== Pilih Rombongan Belajar ==" :items="arrayData.rombel" item-value="rombongan_belajar_id"
            item-title="nama" clearable clear-icon="tabler-x" :loading="loading.rombel" :disabled="loading.rombel"
            @update:model-value="changeRombel" />
        </VCol>
      </VRow>
    </VCardText>
    <template v-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>
    </template>
    <CetakRaporTabel v-else-if="form.rombongan_belajar_id" :key="form.rombongan_belajar_id" :siswa="arrayData.siswa"
      :form="form" :nama-rombel="namaRombel" />
  </VCard>
</template>
