<script setup>
import { Indonesian } from 'flatpickr/dist/l10n/id.js'
import { buatZipPdf } from '@/utils/zipPdf'

// Transkrip Nilai (Admin): Kelas X–XII per semester dari nilai akhir rapor — siswa aktif maupun alumni
// (pilih tahun pelajaran lama). PDF per siswa / ZIP satu kelas (dirakit di browser), Excel per siswa / per kelas.
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Transkrip Nilai',
  },
})

const sekolahId = $user.sekolah_id
const daftarSemester = ref([])
const daftarRombel = ref([])
const siswa = ref([])
const namaRombel = ref('')
const pilih = ref({ semester_id: null, rombongan_belajar_id: null })
const loading = ref({ awal: true, rombel: false, siswa: false, setelan: false })
const setelan = ref({ nomor: '', tanggal: null, desimal: 2, kertas: 'A4' })
const pilihanKertas = [
  { value: 'A4', title: 'A4 (210 × 297 mm)' },
  { value: 'F4', title: 'F4 / Folio (215 × 330 mm)' },
]
const notif = ref({ color: '', title: '', text: '' })
const isAlertDialogVisible = ref(false)
const pilihanDesimal = [
  { value: 2, title: '2 angka desimal (mis. 85,33)' },
  { value: 0, title: 'Dibulatkan (mis. 85)' },
]
const dateConfig = { locale: Indonesian, altFormat: 'j F Y', altInput: true }

onMounted(async () => {
  try {
    const { data } = await useApi(createUrl('/transkrip'))
    daftarSemester.value = data.value?.semester ?? []
    if (data.value?.setelan) setelan.value = { ...data.value.setelan }
    const aktif = daftarSemester.value.find(s => s.semester_id == $semester.semester_id)
    pilih.value.semester_id = aktif ? aktif.semester_id : daftarSemester.value[0]?.semester_id ?? null
    if (pilih.value.semester_id) await muatRombel()
  } finally {
    loading.value.awal = false
  }
})

const muatRombel = async () => {
  pilih.value.rombongan_belajar_id = null
  daftarRombel.value = []
  siswa.value = []
  if (!pilih.value.semester_id) return
  loading.value.rombel = true
  try {
    const { data } = await useApi(createUrl('/transkrip/rombel', { query: { semester_id: pilih.value.semester_id } }))
    daftarRombel.value = data.value ?? []
  } finally {
    loading.value.rombel = false
  }
}

const muatSiswa = async () => {
  siswa.value = []
  namaRombel.value = ''
  if (!pilih.value.rombongan_belajar_id) return
  loading.value.siswa = true
  try {
    const { data } = await useApi(createUrl('/transkrip/siswa', { query: { rombongan_belajar_id: pilih.value.rombongan_belajar_id } }))
    siswa.value = data.value?.siswa ?? []
    namaRombel.value = data.value?.nama_rombel ?? ''
  } finally {
    loading.value.siswa = false
  }
}

const simpanSetelan = async () => {
  loading.value.setelan = true
  await $api('/transkrip/setelan', {
    method: 'POST',
    body: {
      nomor: setelan.value.nomor || null,
      tanggal: setelan.value.tanggal || null,
      desimal: setelan.value.desimal,
      kertas: setelan.value.kertas,
    },
    onResponse({ response }) {
      const res = response._data
      loading.value.setelan = false
      if (res?.setelan) setelan.value = { ...res.setelan }
      notif.value = {
        color: response.ok ? 'success' : 'error',
        title: response.ok ? 'Berhasil!' : 'Gagal!',
        text: res?.text ?? res?.message ?? 'Pengaturan transkrip gagal disimpan.',
      }
      isAlertDialogVisible.value = true
    },
  }).catch(() => { loading.value.setelan = false })
}

const urlPdf = item => `/cetak/transkrip-nilai/${item.peserta_didik_id}/${sekolahId}`
const urlExcelSiswa = item => `/downloads/transkrip-nilai-siswa/${sekolahId}/${item.peserta_didik_id}`
const urlExcelKelas = computed(() => `/downloads/transkrip-nilai/${sekolahId}/${pilih.value.rombongan_belajar_id}`)

// ── PDF semua siswa → satu ZIP (PDF tetap per siswa), 3 unduhan sekaligus; server tidak kena batas waktu ──
const zip = ref({ jalan: false, selesai: 0, total: 0, sekarang: '', gagal: [] })
const hasilZip = ref({ tampil: false, pesan: '', gagal: [] })
const bersihkanNama = teks => String(teks || '').replace(/[\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim()

const unduhZip = async () => {
  const daftar = siswa.value
  if (!daftar.length || zip.value.jalan) return
  zip.value = { jalan: true, selesai: 0, total: daftar.length, sekarang: '', gagal: [] }
  const berkas = new Array(daftar.length)
  let antre = 0
  const pekerja = async () => {
    while (antre < daftar.length) {
      const i = antre++
      const item = daftar[i]
      zip.value.sekarang = item.nama
      try {
        const res = await fetch(urlPdf(item), { credentials: 'same-origin' })
        if (!res.ok || !(res.headers.get('content-type') || '').includes('pdf')) throw new Error(`HTTP ${res.status}`)
        berkas[i] = {
          nama: `${String(i + 1).padStart(2, '0')}. ${bersihkanNama(item.nama)} - Transkrip Nilai.pdf`,
          isi: new Uint8Array(await res.arrayBuffer()),
        }
      } catch (e) {
        zip.value.gagal.push(item.nama)
      } finally {
        zip.value.selesai++
      }
    }
  }
  await Promise.all([pekerja(), pekerja(), pekerja()])
  const ada = berkas.filter(Boolean)
  if (ada.length) {
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(buatZipPdf(ada))
    tautan.download = `Transkrip Nilai - ${bersihkanNama(namaRombel.value) || 'Kelas'}.zip`
    document.body.appendChild(tautan)
    tautan.click()
    tautan.remove()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 60000)
  }
  hasilZip.value = {
    tampil: true,
    pesan: ada.length ? `${ada.length} PDF transkrip berhasil dimasukkan ke ZIP.` : 'Tidak ada PDF transkrip yang berhasil dibuat.',
    gagal: [...zip.value.gagal],
  }
  zip.value.jalan = false
}
</script>

<template>
  <section>
    <VCard class="mb-6">
      <VCardItem class="pb-4">
        <VCardTitle>Transkrip Nilai</VCardTitle>
        <VCardSubtitle>Nilai akhir rapor Kelas X–XII per semester. Pilih tahun pelajaran lama untuk mencetak transkrip alumni.</VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VCardText v-if="loading.awal" class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-6" />
      </VCardText>
      <VCardText v-else>
        <VExpansionPanels class="mb-6">
          <VExpansionPanel>
            <VExpansionPanelTitle>
              <VIcon icon="tabler-settings" class="me-2" /> Pengaturan Transkrip
            </VExpansionPanelTitle>
            <VExpansionPanelText>
              <VRow>
                <VCol cols="12" md="6">
                  <AppTextField v-model="setelan.nomor" label="Format Nomor Surat"
                    placeholder="mis. 421.5/{nis}/SMK-BU1/{tahun}"
                    hint="Kosong = baris Nomor tidak tampil. {nis}, {nisn}, {tahun} diganti otomatis." persistent-hint />
                </VCol>
                <VCol cols="12" md="6">
                  <AppDateTimePicker v-model="setelan.tanggal" label="Tanggal Transkrip"
                    placeholder="Kosong = tanggal hari ini" :config="dateConfig" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect v-model="setelan.desimal" :items="pilihanDesimal" label="Kolom Rata-rata" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect v-model="setelan.kertas" :items="pilihanKertas" label="Ukuran Kertas" />
                </VCol>
                <VCol cols="12" class="d-flex align-center gap-4 flex-wrap">
                  <VBtn :loading="loading.setelan" :disabled="loading.setelan" @click="simpanSetelan">Simpan Pengaturan</VBtn>
                  <span class="text-body-2">Logo Dinas &amp; Gambar Kop diatur di <RouterLink :to="{ name: 'pengaturan-umum' }">Pengaturan Umum</RouterLink>.</span>
                </VCol>
              </VRow>
            </VExpansionPanelText>
          </VExpansionPanel>
        </VExpansionPanels>

        <VRow>
          <VCol cols="12" md="6">
            <AppSelect v-model="pilih.semester_id" :items="daftarSemester" item-title="nama" item-value="semester_id"
              label="Tahun Pelajaran" placeholder="== Pilih Tahun Pelajaran ==" @update:model-value="muatRombel" />
          </VCol>
          <VCol cols="12" md="6">
            <AppSelect v-model="pilih.rombongan_belajar_id" :items="daftarRombel" item-title="nama"
              item-value="rombongan_belajar_id" label="Rombongan Belajar" placeholder="== Pilih Rombongan Belajar =="
              :loading="loading.rombel" :disabled="loading.rombel || !daftarRombel.length" clearable
              clear-icon="tabler-x" @update:model-value="muatSiswa" />
          </VCol>
        </VRow>
      </VCardText>

      <template v-if="loading.siswa">
        <VDivider />
        <VCardText class="text-center">
          <VProgressCircular :size="60" indeterminate color="error" class="my-6" />
        </VCardText>
      </template>
      <template v-else-if="siswa.length">
        <VDivider />
        <VCardText>
          <div class="d-flex flex-wrap gap-2">
            <VBtn color="error" variant="tonal" prepend-icon="tabler-file-zip" :loading="zip.jalan" :disabled="zip.jalan"
              @click="unduhZip">
              PDF Semua Siswa (ZIP)
            </VBtn>
            <VBtn color="success" variant="tonal" prepend-icon="tabler-file-spreadsheet" :href="urlExcelKelas"
              target="_blank" :disabled="zip.jalan">
              Excel Satu Kelas
            </VBtn>
          </div>
          <div v-if="zip.jalan" class="mt-3">
            <VProgressLinear :model-value="zip.total ? (zip.selesai / zip.total) * 100 : 0" color="primary" height="8"
              rounded />
            <div class="text-caption mt-1">
              Menyiapkan transkrip: {{ zip.selesai }} / {{ zip.total }} — {{ zip.sekarang }}. Jangan tutup halaman ini.
            </div>
          </div>
        </VCardText>
        <VTable class="text-no-wrap">
          <thead>
            <tr>
              <th>Peserta Didik</th>
              <th class="text-center">PDF</th>
              <th class="text-center">Excel</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in siswa" :key="item.peserta_didik_id">
              <td>
                <ProfileSiswa :item="item" />
              </td>
              <td class="text-center">
                <VBtn size="x-large" icon="tabler-file-type-pdf" color="error" variant="text" :href="urlPdf(item)"
                  target="_blank" />
              </td>
              <td class="text-center">
                <VBtn size="x-large" icon="tabler-file-spreadsheet" color="success" variant="text"
                  :href="urlExcelSiswa(item)" target="_blank" />
              </td>
            </tr>
          </tbody>
        </VTable>
      </template>
      <VCardText v-else-if="pilih.rombongan_belajar_id" class="text-center">
        Belum ada anggota di rombongan belajar ini.
      </VCardText>
    </VCard>

    <VDialog v-model="hasilZip.tampil" max-width="480">
      <VCard>
        <VCardTitle class="pt-4">Unduh ZIP</VCardTitle>
        <VCardText>
          <div>{{ hasilZip.pesan }}</div>
          <div v-if="hasilZip.gagal.length" class="mt-3 text-error">
            Gagal dibuat ({{ hasilZip.gagal.length }}) — unduh satu per satu dari tabel:
            <ul class="mt-1 ms-4">
              <li v-for="nama in hasilZip.gagal" :key="nama">{{ nama }}</li>
            </ul>
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn color="primary" @click="hasilZip.tampil = false">Tutup</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
    <AlertDialog v-model:isDialogVisible="isAlertDialogVisible" :confirm-color="notif.color"
      :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="isAlertDialogVisible = false" />
  </section>
</template>
