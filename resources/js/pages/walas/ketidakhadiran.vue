<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Ketidakhadiran'
  },
})
onMounted(async () => {
  await fetchData();
});
const loading = ref({
  body: false,
  table: false,
})
const defaultForm = ref({
  user_id: $user.user_id,
  guru_id: $user.guru_id,
  sekolah_id: $user.sekolah_id,
  semester_id: $semester.semester_id,
  periode_aktif: $semester.nama,
  aksi: 'ketidakhadiran',
})
const form = ref({
  sakit: {},
  izin: {},
  alpa: {},
})
const arrayData = ref({
  siswa: [],
})
const confirmed = ref(false)
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const notif = ref({
  color: null,
  title: null,
  text: null,
})
const errors = ref({
  dudi_id: null,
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
    arrayData.value.siswa = getData.data_siswa
    getData.data_siswa.forEach((siswa) => {
      form.value.sakit[siswa.anggota_rombel.anggota_rombel_id] = siswa.anggota_rombel.absensi?.sakit ?? 0
      form.value.izin[siswa.anggota_rombel.anggota_rombel_id] = siswa.anggota_rombel.absensi?.izin ?? 0
      form.value.alpa[siswa.anggota_rombel.anggota_rombel_id] = siswa.anggota_rombel.absensi?.alpa ?? 0
    })
    tandaiTersimpan()
  } catch (error) {
    console.error(error);
  } finally {
    loading.value.body = false;
  }
}
const onSubmit = async () => {
  confirmed.value = true
  const mergedForm = { ...defaultForm.value, ...form.value };
  await $api("/walas/save", {
    method: "POST",
    body: mergedForm,
    onResponseError({ response }) {
      console.log('ERROR:', response._data.errors);
      confirmed.value = false
    },
    onResponse({ response }) {
      confirmed.value = false
      let getData = response._data
      if (!getData.errors) {
        isNotifVisible.value = true
        notif.value = getData
        if (getData.color === 'success') {
          tandaiTersimpan()
          hasilImpor.value = null
        }
      }
    }
  })
}

// ---------------------------------------------------------------- Unggah Excel (KetidakhadiranExcelController)
// Angka dari Excel hanya dimasukkan ke tabel; tersimpan setelah tombol Simpan ditekan.
const JENIS = ['sakit', 'izin', 'alpa']
const tersimpan = ref({})
const tandaiTersimpan = () => {
  tersimpan.value = Object.fromEntries(JENIS.map(j => [j, { ...form.value[j] }]))
}
const berubah = id => JENIS.some(j => String(form.value[j][id] ?? '') !== String(tersimpan.value[j]?.[id] ?? ''))
const jumlahBerubah = computed(() => arrayData.value.siswa.filter(s => berubah(s.anggota_rombel.anggota_rombel_id)).length)
const hasilImpor = ref(null)
const mengunduh = ref(false)
const mengunggah = ref(false)
const refBerkas = ref()
const galatImpor = ref('')

const unduhTemplate = async () => {
  mengunduh.value = true
  galatImpor.value = ''
  try {
    const res = await $api.raw('/walas/ketidakhadiran/template', {
      query: { semester_id: $semester.semester_id },
      responseType: 'blob',
    })
    const nama = res.headers.get('content-disposition')?.match(/filename="?([^";]+)"?/)?.[1] || 'ketidakhadiran.xlsx'
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(res._data)
    tautan.download = nama
    tautan.click()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 10000)
  } catch (error) {
    galatImpor.value = 'Template gagal diunduh.'
  } finally {
    mengunduh.value = false
  }
}
const pilihBerkas = () => refBerkas.value?.click()
const unggah = async e => {
  const berkas = e.target.files?.[0]
  e.target.value = ''
  if (!berkas)
    return
  mengunggah.value = true
  galatImpor.value = ''
  hasilImpor.value = null
  const data = new FormData()
  data.append('berkas', berkas)
  data.append('semester_id', $semester.semester_id)
  try {
    const res = await $api('/walas/ketidakhadiran/impor', { method: 'POST', body: data })
    let terisi = 0
    Object.entries(res.isi || {}).forEach(([id, nilai]) => {
      if (form.value.sakit[id] === undefined)
        return // siswa tidak ada di tabel ini
      JENIS.forEach(j => { form.value[j][id] = nilai[j] })
      terisi++
    })
    hasilImpor.value = { ...res, terisi, berkas: berkas.name }
  } catch (error) {
    galatImpor.value = error?.response?._data?.message || error?.data?.message || 'Berkas gagal dibaca.'
  } finally {
    mengunggah.value = false
  }
}
const batalkanImpor = () => {
  JENIS.forEach(j => { form.value[j] = { ...tersimpan.value[j] } })
  hasilImpor.value = null
}
</script>
<template>
  <VCard>
    <VCardItem class="pb-4">
      <VCardTitle>Ketidakhadiran</VCardTitle>
    </VCardItem>
    <template v-if="loading.body">
      <VDivider />
      <VCardText class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>
    </template>
    <template v-else>
      <VCardText v-if="arrayData.siswa.length" class="pt-0">
        <div class="kotak-impor pa-4 rounded">
          <div class="d-flex align-center flex-wrap gap-3">
            <div class="flex-grow-1">
              <div class="d-flex align-center gap-2">
                <VIcon icon="tabler-file-spreadsheet" color="primary" />
                <h6 class="text-h6">Isi dari Excel</h6>
              </div>
              <p class="text-body-2 mb-0 mt-1">
                Unduh template berisi siswa kelas Anda, isi Sakit / Izin / Tanpa Keterangan, lalu unggah. Angka masuk ke
                tabel dulu (belum tersimpan); periksa, lalu tekan <strong>Simpan</strong>. Rekap absensi lain juga bisa
                diunggah asal punya kolom NISN atau Nama dan kolom Sakit, Izin, Tanpa Keterangan (atau S, I, A).
              </p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
              <VBtn variant="tonal" prepend-icon="tabler-download" :loading="mengunduh" @click="unduhTemplate">
                Unduh Template
              </VBtn>
              <VBtn prepend-icon="tabler-upload" :loading="mengunggah" @click="pilihBerkas">Unggah Excel</VBtn>
              <input ref="refBerkas" type="file" accept=".xlsx,.xls,.csv" hidden @change="unggah">
            </div>
          </div>
          <VAlert v-if="galatImpor" type="error" variant="tonal" density="compact" class="mt-3">{{ galatImpor }}</VAlert>
          <VAlert v-if="hasilImpor" :type="hasilImpor.masalah.length ? 'warning' : 'success'" variant="tonal" class="mt-3">
            <div>
              <strong>{{ hasilImpor.terisi }}</strong> dari {{ arrayData.siswa.length }} siswa terisi dari
              <em>{{ hasilImpor.berkas }}</em>. <strong>Belum tersimpan</strong>: periksa tabel, lalu tekan Simpan.
            </div>
            <div v-if="hasilImpor.masalah.length" class="mt-2">
              {{ hasilImpor.masalah.length }} baris dilewati:
              <ul class="ms-4">
                <li v-for="(m, i) in hasilImpor.masalah.slice(0, 20)" :key="i">
                  Baris {{ m.baris }}{{ m.nama ? ` (${m.nama})` : '' }}: {{ m.alasan }}
                </li>
                <li v-if="hasilImpor.masalah.length > 20">dan {{ hasilImpor.masalah.length - 20 }} lainnya</li>
              </ul>
            </div>
            <VBtn size="small" variant="text" color="secondary" class="mt-1 px-0" @click="batalkanImpor">
              Batalkan isian dari Excel
            </VBtn>
          </VAlert>
        </div>
      </VCardText>
      <VForm @submit.prevent="onSubmit">
        <VTable v-if="arrayData.siswa.length">
          <thead>
            <tr>
              <th class="text-center">Nama Peserta Didik</th>
              <th class="text-center">Sakit</th>
              <th class="text-center">Izin</th>
              <th class="text-center">Tanpa Keterangan</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in arrayData.siswa" :key="item.anggota_rombel.anggota_rombel_id"
              :class="{ 'baris-berubah': berubah(item.anggota_rombel.anggota_rombel_id) }">
              <td>
                <ProfileSiswa :item="item" />
              </td>
              <td>
                <AppTextField v-model="form.sakit[item.anggota_rombel.anggota_rombel_id]" />
              </td>
              <td>
                <AppTextField v-model="form.izin[item.anggota_rombel.anggota_rombel_id]" />
              </td>
              <td>
                <AppTextField v-model="form.alpa[item.anggota_rombel.anggota_rombel_id]" />
              </td>
            </tr>
          </tbody>
        </VTable>
        <VCardText class="d-flex justify-end align-center flex-wrap gap-3 pt-5 overflow-visible" v-if="arrayData.siswa.length">
          <span v-if="jumlahBerubah" class="text-body-2 text-warning font-weight-medium me-auto">
            <VIcon icon="tabler-alert-circle" size="18" /> {{ jumlahBerubah }} siswa belum disimpan
          </span>
          <VBtn variant="elevated" type="submit" :loading="confirmed" :disabled="confirmed">
            Simpan
          </VBtn>
        </VCardText>
      </VForm>
    </template>
    <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isNotifVisible"
      confirmation-question="Apakah Anda yakin?" confirmation-text="Tindakan ini tidak dapat dikembalikan!"
      :confirm-color="notif.color" :confirm-title="notif.title" :confirm-msg="notif.text" />
  </VCard>
</template>

<style scoped>
.kotak-impor {
  border: 1px dashed rgba(var(--v-theme-primary), 0.45);
  background: rgba(var(--v-theme-primary), 0.04);
}

.baris-berubah {
  background: rgba(var(--v-theme-warning), 0.08);
}
</style>
