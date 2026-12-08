<script setup>
// Panel Admin di Peserta Didik Aktif: unggah pas foto sekaligus (ZIP, nama berkas = NISN/NIS) dan
// togel "Tampilkan foto siswa di cover rapor" (setting foto_rapor). Backend: PdController foto_info/foto_setelan/upload_foto.
const emit = defineEmits(['diperbarui'])

const info = ref({ tampil_di_rapor: false, jumlah_siswa: 0, jumlah_berfoto: 0 })
const zip = ref(null)
const loading = ref({ info: false, setelan: false, unggah: false })
const isAlertDialogVisible = ref(false)
const notif = ref({ color: '', title: '', text: '' })

const dasar = () => ({ sekolah_id: $user.sekolah_id, semester_id: $semester.semester_id })
const tampilkan = data => {
  notif.value = data
  isAlertDialogVisible.value = true
}
// 403/422/500 tetap punya pesan: modal tanpa color/title/text tampil kosong.
const pesanGagal = data => ({
  color: 'error',
  title: 'Gagal!',
  text: data?.text || Object.values(data?.errors || {})[0]?.[0] || data?.message || 'Terjadi kesalahan. Coba lagi.',
})

const muatInfo = async () => {
  loading.value.info = true
  try {
    info.value = await $api('/referensi/pd/foto-info', { query: dasar() })
  } catch (error) {
    console.error(error)
  } finally {
    loading.value.info = false
  }
}
onMounted(muatInfo)

const ubahSetelan = async val => {
  loading.value.setelan = true
  try {
    const data = await $api('/referensi/pd/foto-setelan', {
      method: 'POST',
      body: { ...dasar(), periode_aktif: $semester.nama, tampil_di_rapor: !!val },
    })
    info.value.tampil_di_rapor = data.tampil_di_rapor
    tampilkan(data)
  } catch (error) {
    info.value.tampil_di_rapor = !val
    tampilkan(pesanGagal(error?.data))
  } finally {
    loading.value.setelan = false
  }
}

const unggah = async () => {
  if (!zip.value) return
  loading.value.unggah = true
  const body = new FormData()
  body.append('zip_file', zip.value)
  body.append('sekolah_id', $user.sekolah_id)
  body.append('semester_id', $semester.semester_id)
  try {
    const data = await $api('/referensi/pd/upload-foto', { method: 'POST', body })
    tampilkan(data)
    if (data?.hasil?.tersimpan) {
      zip.value = null
      await muatInfo()
      emit('diperbarui')
    }
  } catch (error) {
    tampilkan(pesanGagal(error?.data))
  } finally {
    loading.value.unggah = false
  }
}
</script>
<template>
  <VCard class="mb-6">
    <VCardItem class="pb-2">
      <VCardTitle>Foto Siswa</VCardTitle>
      <VCardSubtitle>
        <template v-if="loading.info">Memuat…</template>
        <template v-else>{{ info.jumlah_berfoto }} dari {{ info.jumlah_siswa }} siswa aktif sudah punya foto</template>
      </VCardSubtitle>
    </VCardItem>
    <VCardText>
      <VSwitch :model-value="info.tampil_di_rapor" :loading="loading.setelan" :disabled="loading.setelan || loading.info"
        color="success" label="Tampilkan foto siswa di cover rapor (kotak Pas Foto 3 x 4)" hide-details
        @update:model-value="ubahSetelan" />
      <div class="text-caption mb-4 ms-1">
        Aktif = foto siswa dicetak di halaman identitas rapor. Nonaktif / siswa belum punya foto = kotak "Pas Foto 3 x 4"
        tetap kosong.
      </div>
      <VRow>
        <VCol cols="12" md="8">
          <VFileInput v-model="zip" accept=".zip,application/zip" label="Unggah foto sekaligus (ZIP)"
            prepend-icon="tabler-file-zip" :disabled="loading.unggah" hide-details />
        </VCol>
        <VCol cols="12" md="4" class="d-flex align-center">
          <VBtn block prepend-icon="tabler-upload" :loading="loading.unggah" :disabled="!zip" @click="unggah">
            Unggah & Pasang Foto
          </VBtn>
        </VCol>
      </VRow>
      <div class="text-caption mt-3">
        Nama tiap foto = <b>NISN</b> atau <b>NIS</b> siswa, contoh <code>0081234567.jpg</code> atau <code>123123.jpg</code>.
        Format JPG/PNG, ZIP maksimal 10 MB (bagi per kelas bila lebih besar). Foto otomatis dipotong 3 x 4,
        diganti namanya, dan dipasang ke siswa yang cocok; foto lama siswa itu diganti.
      </div>
    </VCardText>
    <AlertDialog v-model:isDialogVisible="isAlertDialogVisible" :confirm-color="notif.color"
      :confirm-title="notif.title" :confirm-msg="notif.text" />
  </VCard>
</template>
