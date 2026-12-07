<script setup>
// Isi tabel + unduh ZIP: components/CetakRaporTabel.vue (sama dengan halaman Admin "Cetak Rapor Kelas").
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Cetak Rapor'
  },
})
onMounted(async () => {
  await fetchData();
});
const loading = ref({
  body: false,
})
const defaultForm = ref({
  user_id: $user.user_id,
  guru_id: $user.guru_id,
  sekolah_id: $user.sekolah_id,
  semester_id: $semester.semester_id,
  periode_aktif: $semester.nama,
  aksi: 'cetak-rapor',
  rapor_pts: false,
  merdeka: false,
  is_ppa: false,
  is_new_ppa: true,
})
const arrayData = ref({
  siswa: [],
  namaRombel: '',
})
const fetchData = async () => {
  loading.value.body = true;
  try {
    const response = await useApi(createUrl('/walas', {
      query: {
        user_id: defaultForm.value.user_id,
        guru_id: defaultForm.value.guru_id,
        sekolah_id: defaultForm.value.sekolah_id,
        semester_id: defaultForm.value.semester_id,
        periode_aktif: defaultForm.value.nama,
        aksi: defaultForm.value.aksi,
      },
    }));
    let getData = response.data.value
    defaultForm.value.rapor_pts = getData.rapor_pts
    defaultForm.value.merdeka = getData.merdeka
    defaultForm.value.is_ppa = getData.is_ppa
    defaultForm.value.is_new_ppa = getData.is_new_ppa
    arrayData.value.siswa = getData.data_siswa
    arrayData.value.namaRombel = getData.nama_rombel || ''
  } catch (error) {
    console.error(error);
  } finally {
    loading.value.body = false;
  }
}
</script>
<template>
  <VCard>
    <VCardItem class="pb-4">
      <VCardTitle>Cetak Rapor</VCardTitle>
    </VCardItem>
    <template v-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>
    </template>
    <CetakRaporTabel v-else :siswa="arrayData.siswa" :form="defaultForm" :nama-rombel="arrayData.namaRombel" />
  </VCard>
</template>
