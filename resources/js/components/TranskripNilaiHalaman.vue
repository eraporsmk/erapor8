<script setup>
import { Indonesian } from 'flatpickr/dist/l10n/id.js'
import { buatZipPdf } from '@/utils/zipPdf'

// Transkrip Nilai (Admin): Kelas X–XII per semester dari nilai akhir rapor — siswa aktif maupun alumni
// (pilih tahun pelajaran lama). PDF per siswa / ZIP satu kelas (dirakit di browser), Excel per siswa / per kelas.
// Dipakai dua halaman (menu sidebar Transkrip Nilai → Semua Kelas / Kelas XII); khususXii = hanya rombel kelas akhir.
// Nilai yang tidak ada di rapor dapat diisi Admin (Edit Nilai per siswa / impor template Excel per kelas) —
// tersimpan terpisah (transkrip_nilai_manual).
// walas = halaman Wali Kelas → Transkrip Nilai: hanya rombel yang ia walikan semester ini (dicari server dari akun
// yang login), PDF per siswa & ZIP saja — tanpa pengaturan, Excel, maupun edit/impor nilai.
const props = defineProps({
  khususXii: { type: Boolean, default: false },
  walas: { type: Boolean, default: false },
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

// Halaman Kelas XII: hanya tahun pelajaran yang punya rombel XII/XIII dan rombel tingkat >= 12
const semesterTampil = computed(() => props.khususXii ? daftarSemester.value.filter(s => s.ada_xii) : daftarSemester.value)
const rombelTampil = computed(() => props.khususXii ? daftarRombel.value.filter(r => Number(r.tingkat) >= 12) : daftarRombel.value)

const rombelWalas = ref(null)
onMounted(async () => {
  if (props.walas) return muatWalas()
  try {
    const { data } = await useApi(createUrl('/transkrip'))
    daftarSemester.value = data.value?.semester ?? []
    if (data.value?.setelan) setelan.value = { ...data.value.setelan }
    const aktif = semesterTampil.value.find(s => s.semester_id == $semester.semester_id)
    pilih.value.semester_id = aktif ? aktif.semester_id : semesterTampil.value[0]?.semester_id ?? null
    if (pilih.value.semester_id) await muatRombel()
  } finally {
    loading.value.awal = false
  }
})

const muatWalas = async () => {
  try {
    const { data } = await useApi(createUrl('/transkrip/walas', { query: { semester_id: $semester.semester_id } }))
    rombelWalas.value = data.value?.rombel ?? null
    siswa.value = data.value?.siswa ?? []
    namaRombel.value = rombelWalas.value?.nama ?? ''
  } finally {
    loading.value.awal = false
  }
}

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

const tampilkanNotif = (ok, res, cadangan) => {
  notif.value = {
    color: ok ? (res?.color || 'success') : 'error',
    title: ok ? (res?.title || 'Berhasil!') : 'Gagal!',
    text: res?.text ?? res?.message ?? cadangan,
  }
  isAlertDialogVisible.value = true
}

// ── Edit Nilai satu siswa: nilai rapor + isian Admin per kolom (isian kosong = pakai nilai rapor) ──
const edit = ref({ tampil: false, memuat: false, menyimpan: false, pd: null, nama: '', kolom: [], mapel: [], isian: {} })
const kelasEdit = computed(() => {
  const grup = []
  edit.value.kolom.forEach(k => {
    const akhir = grup[grup.length - 1]
    if (akhir && akhir.kelas === k.kelas) akhir.jumlah++
    else grup.push({ kelas: k.kelas, jumlah: 1 })
  })
  return grup
})
// Mapel dikelompokkan per kelompok (urutan dari server sudah kelompok → no urut); nomor berlanjut.
const grupEdit = computed(() => {
  const grup = []
  edit.value.mapel.forEach((m, i) => {
    let g = grup[grup.length - 1]
    if (!g || g.kelompok !== m.kelompok) grup.push(g = { kelompok: m.kelompok, baris: [] })
    g.baris.push({ m, no: i + 1 })
  })
  return grup
})
const nilaiAwal = (m, kunci) => m.manual?.[kunci] ?? m.rapor?.[kunci] ?? null
const keAngka = v => {
  if (v === null || v === undefined || String(v).trim() === '') return null
  const n = Number(String(v).replace(',', '.'))
  return Number.isFinite(n) ? n : NaN
}

const muatEdit = async pd => {
  edit.value.memuat = true
  try {
    const { data } = await useApi(createUrl('/transkrip/nilai', { query: { peserta_didik_id: pd } }))
    const d = data.value ?? {}
    const isian = {}
    ;(d.mapel ?? []).forEach(m => {
      isian[m.mata_pelajaran_id] = {}
      ;(d.kolom ?? []).forEach(k => {
        const v = nilaiAwal(m, k.kunci)
        isian[m.mata_pelajaran_id][k.kunci] = v === null ? '' : String(v)
      })
    })
    edit.value = { ...edit.value, nama: d.nama ?? '', kolom: d.kolom ?? [], mapel: d.mapel ?? [], isian }
  } finally {
    edit.value.memuat = false
  }
}

const bukaEdit = async item => {
  edit.value = { tampil: true, memuat: true, menyimpan: false, pd: item.peserta_didik_id, nama: item.nama, kolom: [], mapel: [], isian: {} }
  await muatEdit(item.peserta_didik_id)
}

const kelasSel = (m, kunci) => {
  const v = keAngka(edit.value.isian[m.mata_pelajaran_id]?.[kunci])
  if (Number.isNaN(v) || (v !== null && (v < 0 || v > 100))) return 'sel-salah'
  const rapor = m.rapor?.[kunci] ?? null
  if (v !== null && (rapor === null || Math.abs(v - rapor) >= 0.005)) return 'sel-isian'
  if (v === null && m.diharapkan?.[kunci]) return 'sel-kosong'
  return ''
}

const simpanEdit = async () => {
  const kirim = []
  for (const m of edit.value.mapel) {
    for (const k of edit.value.kolom) {
      const v = keAngka(edit.value.isian[m.mata_pelajaran_id]?.[k.kunci])
      if (Number.isNaN(v) || (v !== null && (v < 0 || v > 100))) {
        tampilkanNotif(false, { text: `Nilai ${m.nama} (Kelas ${k.kelas} Smt ${k.semester}) harus angka 0–100.` })
        return
      }
      const awal = nilaiAwal(m, k.kunci)
      if (v !== awal) kirim.push({ mata_pelajaran_id: m.mata_pelajaran_id, kunci: k.kunci, nilai: v })
    }
  }
  if (!kirim.length) {
    edit.value.tampil = false
    return
  }
  edit.value.menyimpan = true
  await $api('/transkrip/nilai', {
    method: 'POST',
    body: { peserta_didik_id: edit.value.pd, nilai: kirim },
    onResponse({ response }) {
      edit.value.menyimpan = false
      if (response.ok) edit.value.tampil = false
      tampilkanNotif(response.ok, response._data, 'Nilai transkrip gagal disimpan.')
    },
  }).catch(() => { edit.value.menyimpan = false })
}

// ── Impor Excel satu kelas: pilih kolom → unduh template (sudah berisi nilai sekarang) → isi → unggah ──
const impor = ref({ tampil: false, kunci: null, berkas: null, memuat: false, kesalahan: [] })
const kolomImpor = computed(() => {
  const maks = Math.max(12, ...daftarRombel.value.map(r => Number(r.tingkat) || 0))
  const romawi = { 10: 'X', 11: 'XI', 12: 'XII', 13: 'XIII' }
  const hasil = []
  for (let t = 10; t <= maks; t++) {
    [1, 2].forEach(s => hasil.push({ value: `${t}-${s}`, title: `Kelas ${romawi[t] ?? t} Semester ${s}` }))
  }
  return hasil
})
const urlTemplate = computed(() => impor.value.kunci
  ? `/downloads/transkrip-nilai-template/${sekolahId}/${pilih.value.rombongan_belajar_id}/${impor.value.kunci}` : null)
const bukaImpor = () => {
  impor.value = { tampil: true, kunci: impor.value.kunci, berkas: null, memuat: false, kesalahan: [] }
}
const unggahImpor = async () => {
  const berkas = Array.isArray(impor.value.berkas) ? impor.value.berkas[0] : impor.value.berkas
  if (!berkas) return
  const form = new FormData()
  form.append('rombongan_belajar_id', pilih.value.rombongan_belajar_id)
  form.append('berkas', berkas)
  impor.value.memuat = true
  impor.value.kesalahan = []
  await $api('/transkrip/impor', {
    method: 'POST',
    body: form,
    onResponse({ response }) {
      const res = response._data
      impor.value.memuat = false
      impor.value.kesalahan = res?.kesalahan ?? Object.values(res?.errors ?? {}).flat()
      if (response.ok && !impor.value.kesalahan.length) impor.value.tampil = false
      tampilkanNotif(response.ok, res, 'Impor gagal.')
    },
  }).catch(() => { impor.value.memuat = false })
}
</script>

<template>
  <section>
    <VCard class="mb-6">
      <VCardItem class="pb-4">
        <VCardTitle>{{ khususXii ? 'Transkrip Nilai Kelas XII' : 'Transkrip Nilai' }}</VCardTitle>
        <VCardSubtitle v-if="walas" class="text-wrap">
          Transkrip nilai Kelas X–XII siswa di rombel Anda (PDF). Format, tanggal &amp; nilai transkrip diatur Admin.
        </VCardSubtitle>
        <VCardSubtitle v-else class="text-wrap">
          {{ khususXii
            ? 'Rombel kelas XII saja — transkrip lengkap Kelas X–XII untuk lulusan.'
            : 'Nilai akhir rapor Kelas X–XII per semester, semua rombel.' }}
          Pilih tahun pelajaran lama untuk mencetak transkrip alumni.
        </VCardSubtitle>
      </VCardItem>
      <VDivider />
      <VCardText v-if="loading.awal" class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-6" />
      </VCardText>
      <VCardText v-else-if="walas">
        <VAlert v-if="rombelWalas" type="info" variant="tonal" density="compact">
          Rombongan belajar: <strong>{{ rombelWalas.nama }}</strong> — {{ siswa.length }} siswa.
        </VAlert>
        <VAlert v-else type="warning" variant="tonal" density="compact">
          Anda tidak tercatat sebagai wali kelas rombel reguler di semester ini.
        </VAlert>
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
            <AppSelect v-model="pilih.semester_id" :items="semesterTampil" item-title="nama" item-value="semester_id"
              label="Tahun Pelajaran" placeholder="== Pilih Tahun Pelajaran ==" @update:model-value="muatRombel" />
          </VCol>
          <VCol cols="12" md="6">
            <AppSelect v-model="pilih.rombongan_belajar_id" :items="rombelTampil" item-title="nama"
              item-value="rombongan_belajar_id" label="Rombongan Belajar" placeholder="== Pilih Rombongan Belajar =="
              :loading="loading.rombel" :disabled="loading.rombel || !rombelTampil.length" clearable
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
            <template v-if="!walas">
              <VBtn color="success" variant="tonal" prepend-icon="tabler-file-spreadsheet" :href="urlExcelKelas"
                target="_blank" :disabled="zip.jalan">
                Excel Satu Kelas
              </VBtn>
              <VBtn color="primary" variant="tonal" prepend-icon="tabler-file-upload" :disabled="zip.jalan" @click="bukaImpor">
                Isi Nilai via Excel
              </VBtn>
            </template>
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
              <th v-if="!walas" class="text-center">Nilai</th>
              <th class="text-center">PDF</th>
              <th v-if="!walas" class="text-center">Excel</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in siswa" :key="item.peserta_didik_id">
              <td>
                <ProfileSiswa :item="item" />
              </td>
              <td v-if="!walas" class="text-center">
                <VBtn size="x-large" icon="tabler-edit" color="primary" variant="text" @click="bukaEdit(item)" />
              </td>
              <td class="text-center">
                <VBtn size="x-large" icon="tabler-file-type-pdf" color="error" variant="text" :href="urlPdf(item)"
                  target="_blank" />
              </td>
              <td v-if="!walas" class="text-center">
                <VBtn size="x-large" icon="tabler-file-spreadsheet" color="success" variant="text"
                  :href="urlExcelSiswa(item)" target="_blank" />
              </td>
            </tr>
          </tbody>
        </VTable>
      </template>
      <VCardText v-else-if="pilih.rombongan_belajar_id || (walas && rombelWalas)" class="text-center">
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
    <VDialog v-model="edit.tampil" max-width="1200" scrollable :persistent="edit.menyimpan">
      <VCard>
        <VCardItem class="pb-2">
          <VCardTitle>Edit Nilai Transkrip — {{ edit.nama }}</VCardTitle>
          <VCardSubtitle class="text-wrap">
            Nilai awal = nilai rapor e-Rapor. Ubah/isi sel untuk transkrip saja (nilai rapor tidak berubah).
            Kosongkan sel = kembali memakai nilai rapor.
          </VCardSubtitle>
          <div class="d-flex flex-wrap gap-4 mt-2 text-caption">
            <span><span class="contoh sel-isian" /> isian Admin (beda dari rapor)</span>
            <span><span class="contoh sel-kosong" /> mapel dijadwalkan tapi nilai rapor kosong</span>
          </div>
        </VCardItem>
        <VDivider />
        <VCardText v-if="edit.memuat" class="text-center">
          <VProgressCircular :size="60" indeterminate color="error" class="my-6" />
        </VCardText>
        <VCardText v-else-if="!edit.mapel.length" class="text-center">
          Siswa ini belum punya mata pelajaran di rapor mana pun.
        </VCardText>
        <VCardText v-else class="pa-0">
          <div class="tabel-edit-wadah">
            <table class="tabel-edit">
              <thead>
                <tr>
                  <th rowspan="2" class="kol-no">No</th>
                  <th rowspan="2" class="kol-mapel">Mata Pelajaran</th>
                  <th v-for="g in kelasEdit" :key="g.kelas" :colspan="g.jumlah">Kelas {{ g.kelas }}</th>
                </tr>
                <tr>
                  <th v-for="k in edit.kolom" :key="k.kunci" class="baris-2">Smt {{ k.semester }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="g in grupEdit" :key="g.kelompok">
                  <tr class="baris-kelompok">
                    <td :colspan="2 + edit.kolom.length">{{ g.kelompok }}</td>
                  </tr>
                  <tr v-for="b in g.baris" :key="b.m.mata_pelajaran_id">
                    <td class="kol-no">{{ b.no }}</td>
                    <td class="kol-mapel">{{ b.m.nama }}</td>
                    <td v-for="k in edit.kolom" :key="k.kunci" class="sel"
                      :title="b.m.rapor?.[k.kunci] != null ? `Nilai rapor: ${b.m.rapor[k.kunci]}` : 'Tidak ada nilai rapor'">
                      <input v-model="edit.isian[b.m.mata_pelajaran_id][k.kunci]"
                        :class="['input-nilai', kelasSel(b.m, k.kunci)]" inputmode="decimal" maxlength="6">
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </VCardText>
        <VDivider />
        <VCardActions>
          <VSpacer />
          <VBtn color="secondary" :disabled="edit.menyimpan" @click="edit.tampil = false">Batal</VBtn>
          <VBtn color="primary" variant="elevated" :loading="edit.menyimpan" :disabled="edit.memuat || edit.menyimpan"
            @click="simpanEdit">Simpan</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VDialog v-model="impor.tampil" max-width="620" :persistent="impor.memuat">
      <VCard>
        <VCardTitle class="pt-4">Isi Nilai Transkrip via Excel — {{ namaRombel }}</VCardTitle>
        <VCardText>
          <ol class="ms-4 mb-4 text-body-2">
            <li>Pilih kolom semester yang akan diisi (mis. Kelas XI Semester 1).</li>
            <li>Unduh template — sudah berisi nilai yang ada sekarang.</li>
            <li>Isi/ubah nilai (0–100), simpan, lalu unggah kembali di sini.</li>
          </ol>
          <AppSelect v-model="impor.kunci" :items="kolomImpor" label="Kolom Semester" placeholder="== Pilih Kolom ==" />
          <VBtn class="mt-3" color="success" variant="tonal" prepend-icon="tabler-download" :href="urlTemplate"
            target="_blank" :disabled="!urlTemplate">
            Unduh Template
          </VBtn>
          <VFileInput v-model="impor.berkas" class="mt-5" label="Berkas template yang sudah diisi (.xlsx)"
            accept=".xlsx,.xls" prepend-icon="tabler-file-spreadsheet" show-size />
          <div v-if="impor.kesalahan.length" class="mt-3 text-error text-body-2">
            Ada {{ impor.kesalahan.length }} sel yang tidak disimpan:
            <ul class="ms-4 mt-1">
              <li v-for="(k, i) in impor.kesalahan" :key="i">{{ k }}</li>
            </ul>
          </div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn color="secondary" :disabled="impor.memuat" @click="impor.tampil = false">Tutup</VBtn>
          <VBtn color="primary" variant="elevated" :loading="impor.memuat" :disabled="!impor.berkas || impor.memuat"
            @click="unggahImpor">Impor</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <AlertDialog v-model:isDialogVisible="isAlertDialogVisible" :confirm-color="notif.color"
      :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="isAlertDialogVisible = false" />
  </section>
</template>

<style scoped>
.tabel-edit-wadah {
  max-height: 62vh;
  overflow: auto;
}

.tabel-edit {
  width: 100%;
  border-collapse: separate;
  border-spacing: 0;
  font-size: 0.875rem;
}

.tabel-edit th,
.tabel-edit td {
  border-block-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-inline-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  padding: 4px 8px;
}

.tabel-edit thead th {
  position: sticky;
  z-index: 2;
  background: rgb(var(--v-theme-surface));
  font-size: 0.75rem;
  font-weight: 600;
  inset-block-start: 0;
  text-align: center;
  text-transform: uppercase;
  white-space: nowrap;
}

.tabel-edit thead th.baris-2 {
  inset-block-start: 29px;
}

.tabel-edit .kol-no {
  inline-size: 44px;
  text-align: center;
}

.tabel-edit .kol-mapel {
  min-inline-size: 260px;
  text-align: start;
}

.tabel-edit .baris-kelompok td {
  background: rgba(var(--v-theme-primary), 0.06);
  font-size: 0.75rem;
  font-weight: 600;
  padding-block: 6px;
}

.tabel-edit .sel {
  min-inline-size: 72px;
  padding: 3px 6px;
}

.input-nilai {
  border: 1px solid rgba(var(--v-border-color), 0.22);
  border-radius: 6px;
  background: transparent;
  block-size: 30px;
  color: inherit;
  inline-size: 100%;
  outline: none;
  text-align: center;
}

.input-nilai:focus {
  border-color: rgb(var(--v-theme-primary));
  box-shadow: 0 0 0 2px rgba(var(--v-theme-primary), 0.2);
}

.sel-isian {
  border-color: rgba(var(--v-theme-primary), 0.6);
  background: rgba(var(--v-theme-primary), 0.12);
  font-weight: 600;
}

.sel-kosong {
  border-color: rgba(var(--v-theme-warning), 0.7);
  background: rgba(var(--v-theme-warning), 0.14);
}

.sel-salah {
  border-color: rgb(var(--v-theme-error));
  background: rgba(var(--v-theme-error), 0.18);
}

.contoh {
  display: inline-block;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 3px;
  block-size: 14px;
  inline-size: 14px;
  margin-inline-end: 4px;
  vertical-align: middle;
}

.contoh.sel-isian {
  border-color: rgb(var(--v-theme-primary));
  background: rgba(var(--v-theme-primary), 0.3);
}

.contoh.sel-kosong {
  border-color: rgb(var(--v-theme-warning));
  background: rgba(var(--v-theme-warning), 0.35);
}
</style>
