<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Waka',
    title: 'Monitoring \u00bb Unduh Legger',
  },
})
const form = ref({
  tingkat: null,
  rombongan_belajar_id: null,
  semester_id: $semester.semester_id,
  user_id: $user.user_id,
  guru_id: $user.guru_id,
  sekolah_id: $user.sekolah_id,
  merdeka: false,
  is_ppa: false,
})
const arrayData = ref({
  rombel: [],
  siswa: [],
  pembelajaran: [],
})
const loading = ref({
  rombel: false,
  body: false,
})
const getData = async (postData) => {
  const mergedForm = { ...postData, ...form.value };
  await $api("/monitoring/get-data", {
    method: "POST",
    body: mergedForm,
    onResponse({ response }) {
      let getData = response._data;
      if (postData.data == "rombel") {
        arrayData.value.rombel = getData;
      }
      if (postData.data == "legger") {
        arrayData.value.siswa = getData.data_siswa
        arrayData.value.pembelajaran = getData.pembelajaran
        form.value.merdeka = getData.merdeka
        form.value.is_ppa = getData.is_ppa
      }
    },
  });
}
const changeTingkat = async (val) => {
  form.value.rombongan_belajar_id = null;
  arrayData.value.rombel = []
  arrayData.value.siswa = []
  if (val) {
    loading.value.rombel = true;
    await getData({
      data: "rombel",
    }).then(() => {
      loading.value.rombel = false;
    });
  }
}
const changeRombel = async (val) => {
  arrayData.value.siswa = []
  if (val) {
    loading.value.body = true;
    await getData({
      data: "legger",
    }).then(() => {
      loading.value.body = false;
    });
  }
}
const urut = ref("nama") // filter urutan tabel & Excel: nama | peringkat
const unduhLegger = () => {
  if (form.value.rombongan_belajar_id) {
    if (form.value.merdeka || form.value.is_ppa) {
      // ?urut=peringkat → baris Excel ikut urutan peringkat seperti di layar
      var url = `/downloads/leger-nilai-kurmer/${form.value.rombongan_belajar_id}/${form.value.sekolah_id}/${form.value.semester_id}?urut=${urut.value}`
    } else {
      var url = `/downloads/leger-nilai-rapor/${form.value.rombongan_belajar_id}`
    }
    window.open(url, "_blank").focus();
  }
}
</script>
<template>
  <VCard class="mb-6">
    <VCardItem class="pb-4">
      <VCardTitle>Monitoring &raquo; Unduh Legger</VCardTitle>
    </VCardItem>
    <VDivider />
    <VCardText>
      <VRow>
        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="semester_id">Tahun Pelajaran</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppTextField id="semester_id" :value="$semester.nama" disabled />
            </VCol>
          </VRow>
        </VCol>
        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="tingkat">Tingkat Kelas</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppSelect v-model="form.tingkat" placeholder="== Pilih Tingkat kelas ==" :items="tingkatKelas" clearable
                clear-icon="tabler-x" @update:model-value="changeTingkat" />
            </VCol>
          </VRow>
        </VCol>
        <VCol cols="12">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis" for="rombonganBelajarId">Rombongan
                Belajar</label>
            </VCol>
            <VCol cols="12" md="9">
              <AppSelect v-model="form.rombongan_belajar_id" placeholder="== Pilih Rombongan Belajar == "
                :items="arrayData.rombel" clearable clear-icon="tabler-x" @update:model-value="changeRombel"
                item-value="rombongan_belajar_id" item-title="nama" :loading="loading.rombel"
                :disabled="loading.rombel" />
            </VCol>
          </VRow>
        </VCol>
        <VCol cols="12" v-if="arrayData.siswa.length">
          <VRow no-gutters>
            <VCol cols="12" md="3" class="d-flex align-items-center">
              <label class="v-label text-body-2 text-high-emphasis">Unduh Legger</label>
            </VCol>
            <VCol cols="12" md="9" class="d-flex flex-wrap align-center gap-3">
              <VBtnToggle v-model="urut" mandatory density="compact" variant="outlined" divided color="primary">
                <VBtn value="nama" prepend-icon="tabler-sort-a-z">Urut Nama</VBtn>
                <VBtn value="peringkat" prepend-icon="tabler-trophy">Urut Peringkat</VBtn>
              </VBtnToggle>
              <VBtn prepend-icon="tabler-file-type-xls" @click="unduhLegger">
                Unduh Legger
              </VBtn>
            </VCol>
          </VRow>
        </VCol>
      </VRow>
    </VCardText>
    <template v-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>
    </template>
    <template v-else>
      <LeggerTabel v-if="arrayData.siswa.length" :siswa="arrayData.siswa" :pembelajaran="arrayData.pembelajaran"
        :merdeka="!!form.merdeka" :is-ppa="!!form.is_ppa" :urut="urut" />

    </template>
  </VCard>
</template>
