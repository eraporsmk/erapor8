<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Unduh Legger'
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
  aksi: 'unduh-legger',
  rapor_pts: false,
  merdeka: false,
  is_ppa: false,
  rombongan_belajar_id: null,
})
const arrayData = ref({
  siswa: [],
  pembelajaran: [],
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
        pilihan: 0,
      },
    }));
    let getData = response.data.value
    defaultForm.value.rombongan_belajar_id = getData.rombel.rombongan_belajar_id
    defaultForm.value.merdeka = getData.merdeka
    defaultForm.value.is_ppa = getData.is_ppa
    arrayData.value.siswa = getData.data_siswa
    arrayData.value.pembelajaran = getData.pembelajaran
  } catch (error) {
    console.error(error);
  } finally {
    loading.value.body = false;
  }
}
const urut = ref("nama") // filter urutan tabel & Excel: nama | peringkat
const unduhLegger = () => {
  if (defaultForm.value.rombongan_belajar_id) {
    if (defaultForm.value.merdeka || defaultForm.value.is_ppa) {
      // ?urut=peringkat → baris Excel ikut urutan peringkat seperti di layar
      var url = `/downloads/leger-nilai-kurmer/${defaultForm.value.rombongan_belajar_id}/${defaultForm.value.sekolah_id}/${defaultForm.value.semester_id}?urut=${urut.value}`
    } else {
      var url = `/downloads/leger-nilai-rapor/${defaultForm.value.rombongan_belajar_id}`
    }
    window.open(url, "_blank").focus();
  }
}
</script>
<template>
  <VCard class="mb-6">
    <VCardItem class="pb-4">
      <VCardTitle>Unduh Legger</VCardTitle>
      <template #append>
        <div class="d-flex flex-wrap align-center gap-3">
          <VBtnToggle v-model="urut" mandatory density="compact" variant="outlined" divided color="primary">
            <VBtn value="nama" prepend-icon="tabler-sort-a-z">Urut Nama</VBtn>
            <VBtn value="peringkat" prepend-icon="tabler-trophy">Urut Peringkat</VBtn>
          </VBtnToggle>
          <VBtn prepend-icon="tabler-file-type-xls" @click="unduhLegger">
            Unduh Legger
          </VBtn>
        </div>
      </template>
    </VCardItem>
    <template v-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>
    </template>
    <template v-else>
      <LeggerTabel v-if="arrayData.siswa.length" :siswa="arrayData.siswa" :pembelajaran="arrayData.pembelajaran"
        :merdeka="!!defaultForm.merdeka" :is-ppa="!!defaultForm.is_ppa" :urut="urut" />

    </template>
  </VCard>
</template>
