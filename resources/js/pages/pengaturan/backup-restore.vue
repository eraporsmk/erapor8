<script setup>
import { ofetch } from 'ofetch'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Backup Restore Database',
  },
})
onMounted(async () => {
  await fetchData();
});
onBeforeUnmount(() => {
  hentikanPantau()
  batalUnggah = true
})

const loadingBody = ref(true)
const btnLoading = ref(false)
const listBackup = ref([])
const basePath = ref()
const folder = ref()
const db = ref({})
const data = ref()
const backupTerakhir = ref(null)
const sekarang = ref(0)
const batasUnggah = ref(0)
const batasBerkas = ref(500 * 1048576)
const serverDb = ref(null)
const fetchData = async () => {
  try {
    const response = await useApi(createUrl('/setting', {
      query: {
        data: 'backup',
        semester_id: $semester.semester_id,
      },
    }))
    let getData = response.data.value
    listBackup.value = getData.files
    basePath.value = getData.path
    folder.value = getData.folder
    db.value = getData.db
    backupTerakhir.value = getData.backupTerakhir
    sekarang.value = getData.sekarang
    batasUnggah.value = getData.batasUnggah
    batasBerkas.value = getData.batasBerkas || batasBerkas.value
    serverDb.value = getData.server
  } catch (error) {
    console.error(error);
  } finally {
    loadingBody.value = false;
  }
}
const prosesBackup = async () => {
  btnLoading.value = true
  try {
    data.value = await $api('/setting/proses-backup', {
      method: 'POST',
      body: { semester_id: $semester.semester_id },
    })
  } catch (error) {
    data.value = error?.response?._data || { exitCode: 1, message: 'Backup gagal: server tidak menjawab.', output: [] }
  } finally {
    btnLoading.value = false
    fetchData()
  }
}

// ---------------------------------------------------------------- Pemberitahuan singkat
const snackbar = ref({ tampil: false, warna: 'success', teks: '' })
const beritahu = (warna, teks) => {
  snackbar.value = { tampil: true, warna, teks }
}

// ---------------------------------------------------------------- Unggah berkas (per potongan, maks. 500 MB)
const form = ref({
  zip_file: null,
})
const errors = ref({
  zip_file: null,
})
const uploading = ref(false);
const progress = ref(0);
const tahapUnggah = ref('')
const hasilUnggah = ref(null)
const masalahUnggah = ref([])
const galatUnggah = ref(null)
let batalUnggah = false
const ukuranMB = byte => (byte / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 })
const jeda = ms => new Promise(r => setTimeout(r, ms))
// Potongan kecil supaya lolos batas unggah php.ini (upload_max_filesize / post_max_size) di server mana pun.
const ukuranPotongan = () => {
  const maks = 4 * 1048576
  if (!batasUnggah.value) return maks
  return Math.max(256 * 1024, Math.min(maks, Math.floor(batasUnggah.value * 0.9)))
}
const uploadFile = async () => {
  const berkas = Array.isArray(form.value.zip_file) ? form.value.zip_file[0] : form.value.zip_file
  if (!berkas) return
  errors.value.zip_file = null
  hasilUnggah.value = null
  masalahUnggah.value = []
  galatUnggah.value = null
  if (!/\.zip$/i.test(berkas.name)) {
    errors.value.zip_file = 'Berkas harus berekstensi .zip (hasil Backup e-Rapor).'
    form.value.zip_file = null
    return
  }
  if (berkas.size > batasBerkas.value) {
    errors.value.zip_file = `Ukuran berkas ${ukuranMB(berkas.size)} MB melebihi batas ${ukuranMB(batasBerkas.value)} MB. `
      + `Salin berkas ke folder ${basePath.value}/storage/app/private/${folder.value}/ lalu muat ulang halaman ini.`
    form.value.zip_file = null
    return
  }
  uploading.value = true
  batalUnggah = false
  progress.value = 0
  tahapUnggah.value = 'Mengunggah'
  const id = idAcak()
  let offset = 0
  let potongan = ukuranPotongan()
  let gagalBeruntun = 0
  try {
    while (!batalUnggah) {
      const akhir = Math.min(offset + potongan, berkas.size)
      const fd = new FormData()
      fd.append('id', id)
      fd.append('nama', berkas.name)
      fd.append('ukuran', berkas.size)
      fd.append('offset', offset)
      fd.append('semester_id', $semester.semester_id)
      fd.append('potongan', berkas.slice(offset, akhir), 'potongan.bin')
      if (akhir >= berkas.size) tahapUnggah.value = 'Memeriksa isi berkas (bisa beberapa saat untuk berkas besar)'
      let res
      try {
        res = await $api('/setting/unggah-potongan', { method: 'POST', body: fd })
      } catch (error) {
        const r = error?.response
        if (r?.status === 409 && typeof r._data?.diterima === 'number') {
          offset = r._data.diterima // lanjut dari yang sudah sampai di server
          continue
        }
        if (r?.status === 413 && potongan > 256 * 1024) {
          potongan = Math.floor(potongan / 2) // batas server lebih kecil: perkecil potongan
          continue
        }
        if (!r || r.status >= 500) {
          if (++gagalBeruntun <= 3) { // jaringan putus sesaat: coba lagi
            await jeda(1500 * gagalBeruntun)
            continue
          }
        }
        galatUnggah.value = r?._data?.galat || null
        errors.value.zip_file = r?._data?.errors?.zip_file?.[0] || r?._data?.message
          || 'Berkas gagal diunggah (koneksi ke server terputus). Coba lagi.'
        return
      }
      gagalBeruntun = 0
      if (res?.selesai) {
        progress.value = 100
        hasilUnggah.value = res.info
        masalahUnggah.value = res.masalah || []
        beritahu('success', 'Berkas diunggah dan diperiksa: layak dipulihkan.')
        return
      }
      offset = res?.diterima ?? akhir
      progress.value = Math.min(99, Math.floor(offset / berkas.size * 100))
    }
  } finally {
    form.value.zip_file = null
    uploading.value = false
    await fetchData();
  }
}

// ---------------------------------------------------------------- Unduh / hapus
// Unduh lewat API (wajib login Admin) — dulu tautan langsung /downloads/backup/... terbuka tanpa login.
const loadingUnduh = ref({})
const unduhBackup = async (file) => {
  const nama = file.split('/').pop()
  loadingUnduh.value[file] = true
  try {
    const res = await $api.raw(`/setting/unduh-backup/${encodeURIComponent(nama)}`, {
      query: { semester_id: $semester.semester_id },
      responseType: 'blob',
    })
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(res._data)
    tautan.download = nama
    tautan.click()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 10000)
  } catch (error) {
    beritahu('error', `Berkas ${nama} gagal diunduh.`)
  } finally {
    loadingUnduh.value[file] = false
  }
}
const dialogHapus = ref(false)
const berkasHapus = ref(null)
const menghapus = ref(false)
const hapusFile = (item) => {
  berkasHapus.value = item
  dialogHapus.value = true
}
const konfirmasiHapus = async () => {
  if (!berkasHapus.value) return
  menghapus.value = true
  try {
    const res = await $api('/setting/hapus-file', {
      method: 'POST',
      body: {
        zip_file: berkasHapus.value.fileName,
        semester_id: $semester.semester_id,
      },
    })
    beritahu(res?.color === 'success' ? 'success' : 'error', res?.text || 'Berkas backup dihapus.')
    if (hasilUnggah.value?.fileName === berkasHapus.value.fileName) hasilUnggah.value = null
  } catch (error) {
    beritahu('error', error?.response?._data?.text || error?.response?._data?.message || 'Berkas backup gagal dihapus.')
  } finally {
    menghapus.value = false
    dialogHapus.value = false
    await fetchData()
  }
}

// ---------------------------------------------------------------- Restore
const warnaAsal = {
  'Sebelum app:update': 'info',
  'Sebelum restore': 'warning',
  'Unggahan': 'secondary',
  'Backup manual': 'success',
}
const formatWaktu = detik => new Date(detik * 1000).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
const selisih = (detik) => {
  const d = Math.max(0, sekarang.value - detik)
  if (d < 3600) return `${Math.max(1, Math.round(d / 60))} menit lalu`
  if (d < 86400) return `${Math.round(d / 3600)} jam lalu`
  return `${Math.round(d / 86400)} hari lalu`
}
// Backup dianggap "baru" bila kurang dari 1 jam.
const backupBaru = computed(() => backupTerakhir.value && sekarang.value - backupTerakhir.value.waktu < 3600)

const dialogRestore = ref(false)
const tahapDialog = ref('konfirmasi') // konfirmasi | progres | hasil
const berkasRestore = ref(null)
const infoRestore = ref(null)
const serverRestore = ref(null)
const masalahRestore = ref([])
const galatPeriksa = ref(null)
const memeriksa = ref(false)
const backupDulu = ref(true)
const ketikKonfirmasi = ref('')
const statusRestore = ref(null)
const mengirim = ref(false)
const modeUji = ref(false)

const bukaRestore = async (fileName) => {
  berkasRestore.value = fileName.split('/').pop()
  infoRestore.value = null
  serverRestore.value = null
  masalahRestore.value = []
  galatPeriksa.value = null
  backupDulu.value = true
  ketikKonfirmasi.value = ''
  statusRestore.value = null
  tahapDialog.value = 'konfirmasi'
  dialogRestore.value = true
  memeriksa.value = true
  try {
    const res = await $api('/setting/periksa-restore', {
      method: 'POST',
      body: { berkas: berkasRestore.value, semester_id: $semester.semester_id },
    })
    infoRestore.value = res.info
    serverRestore.value = res.server
    masalahRestore.value = res.masalah || []
  } catch (error) {
    const d = error?.response?._data
    galatPeriksa.value = d?.galat || {
      judul: 'Berkas tidak bisa diperiksa',
      penjelasan: d?.message || 'Server tidak menjawab. Periksa koneksi lalu coba lagi.',
      saran: [],
      teknis: '',
      berubah: false,
    }
  } finally {
    memeriksa.value = false
  }
}
const bisaUji = computed(() => infoRestore.value && !masalahRestore.value.length && !mengirim.value)
const bisaRestore = computed(() => bisaUji.value && ketikKonfirmasi.value === 'RESTORE')

const idAcak = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('')
let pemantau = null
const hentikanPantau = () => {
  if (pemantau) clearInterval(pemantau)
  pemantau = null
}
const terapkanStatus = (s) => {
  if (!s || !s.status) return
  statusRestore.value = s
  if (s.status !== 'berjalan') {
    hentikanPantau()
    tahapDialog.value = 'hasil'
  }
}
const pantau = (id) => {
  hentikanPantau()
  pemantau = setInterval(async () => {
    try {
      // Tanpa token: selama restore tabel token diganti; rute ini tidak memerlukan login.
      terapkanStatus(await ofetch(`${import.meta.env.VITE_API_BASE_URL || '/api'}/restore-status/${id}`, {
        headers: { accept: 'application/json' },
      }))
    } catch (e) {
      // 404 sebelum berkas status dibuat / jaringan putus sesaat: coba lagi di putaran berikutnya.
    }
  }, 1500)
}
const mulaiRestore = async (uji = false) => {
  if (uji ? !bisaUji.value : !bisaRestore.value) return
  const id = idAcak()
  modeUji.value = uji
  mengirim.value = true
  tahapDialog.value = 'progres'
  statusRestore.value = { status: 'berjalan', uji, persen: 0, pesan: uji ? 'Memulai uji restore ...' : 'Memulai restore ...', langkah: [], tahap: 'mulai' }
  pantau(id)
  try {
    // Respons datang setelah restore selesai; bila koneksi terputus (batas waktu server), progres tetap dari pemantau.
    const res = await $api('/setting/proses-restore', {
      method: 'POST',
      body: {
        id,
        uji,
        berkas: berkasRestore.value,
        konfirmasi: uji ? null : ketikKonfirmasi.value,
        backup_dulu: backupDulu.value,
        semester_id: $semester.semester_id,
      },
    })
    terapkanStatus(res)
  } catch (error) {
    const r = error?.response
    if (r && r.status >= 400 && r.status < 500) {
      hentikanPantau()
      terapkanStatus({
        status: 'gagal',
        uji,
        pesan: r._data?.message || 'Restore ditolak server.',
        galat: {
          judul: uji ? 'Uji restore ditolak server' : 'Restore ditolak server',
          penjelasan: r._data?.message || `Server menolak permintaan (kode ${r.status}).`,
          saran: r.status === 401 || r.status === 419 ? ['Sesi login habis. Login ulang lalu coba lagi.'] : [],
          teknis: '',
          berubah: false,
        },
        langkah: [],
      })
    }
  } finally {
    mengirim.value = false
  }
}
const ulangiDariKonfirmasi = () => {
  statusRestore.value = null
  ketikKonfirmasi.value = ''
  tahapDialog.value = 'konfirmasi'
}
const daftarTahap = computed(() => (modeUji.value
  ? [
    { kunci: 'periksa', label: 'Periksa berkas & server' },
    { kunci: 'impor', label: 'Uji ganti isi (dibatalkan)' },
  ]
  : [
    { kunci: 'periksa', label: 'Periksa berkas & server' },
    { kunci: 'backup', label: 'Backup dulu' },
    { kunci: 'impor', label: 'Ganti isi database' },
    { kunci: 'update', label: 'Penyesuaian versi' },
  ]))
const urutanTahap = ['mulai', 'periksa', 'backup', 'impor', 'update', 'selesai']
const warnaTahap = (kunci) => {
  const s = statusRestore.value
  if (!s) return 'secondary'
  const sekarangIdx = urutanTahap.indexOf(s.tahap)
  const idx = urutanTahap.indexOf(kunci)
  if (s.status === 'berhasil' || idx < sekarangIdx) return 'success'
  if (idx === sekarangIdx) return s.status === 'berjalan' ? 'primary' : 'error'
  return 'secondary'
}
const galat = computed(() => statusRestore.value?.galat || null)
const judulHasil = computed(() => {
  const s = statusRestore.value
  if (!s) return ''
  if (s.status === 'berhasil') return s.uji ? 'Uji restore berhasil' : 'Restore berhasil'
  return galat.value?.judul || s.pesan || (s.uji ? 'Uji restore gagal' : 'Restore gagal')
})
const tersalin = ref(false)
const salinTeknis = async (g) => {
  const teks = [
    `${g.judul}`,
    g.penjelasan,
    `Berkas: ${berkasRestore.value}`,
    serverRestore.value ? `Server: PostgreSQL ${serverRestore.value.versi}, database ${serverRestore.value.database}` : '',
    '',
    g.teknis,
  ].filter(v => v !== undefined).join('\n')
  try {
    await navigator.clipboard.writeText(teks)
  } catch (e) {
    const t = document.createElement('textarea')
    t.value = teks
    document.body.appendChild(t)
    t.select()
    document.execCommand('copy')
    t.remove()
  }
  tersalin.value = true
  setTimeout(() => { tersalin.value = false }, 2000)
}
const tutupRestore = async () => {
  dialogRestore.value = false
  await fetchData()
}
const loginUlang = () => {
  ;['userAbilityRules', 'userData', 'accessToken', 'sekolah', 'semester', 'roles', 'profilePhotoPath', 'languages'].forEach(k => {
    useCookie(k).value = null
  })
  localStorage.removeItem('adminAsal')
  window.location.replace('/login')
}
</script>
<template>
  <section>
    <VCard class="mb-6">
      <VCardItem class="pb-6">
        <VCardTitle>Backup Database</VCardTitle>
        <VCardSubtitle v-if="backupTerakhir">
          Backup terakhir: {{ formatWaktu(backupTerakhir.waktu) }} ({{ selisih(backupTerakhir.waktu) }})
        </VCardSubtitle>
        <VCardSubtitle v-if="serverDb">
          Database: <code>{{ serverDb.database }}</code> — PostgreSQL {{ serverDb.versi }}
        </VCardSubtitle>
        <template #append>
          <VBtn prepend-icon="tabler-database" @click="prosesBackup" :loading="btnLoading" :disabled="btnLoading">
            Proses Backup
          </VBtn>
        </template>
      </VCardItem>
      <template v-if="loadingBody">
        <VDivider />
        <VCardText class="text-center">
          <VProgressCircular :size="60" indeterminate color="error" />
        </VCardText>
      </template>
      <template v-else>
        <template v-if="data">
          <VCardText>
            <VAlert :color="data.exitCode ? 'error' : 'success'" variant="tonal" closable @click:close="data = null">
              <h2 class="mt-4 mb-4">{{ data.message }}</h2>
              <ul>
                <li v-for="(output, i) in data.output" :key="i">
                  {{ output }}
                </li>
              </ul>
            </VAlert>
          </VCardText>
        </template>
        <VTable class="text-no-wrap">
          <thead>
            <tr>
              <th>Waktu Backup</th>
              <th>Nama Berkas</th>
              <th>Asal</th>
              <th>Ukuran</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <template v-if="listBackup.length">
              <tr v-for="item in listBackup" :key="item.fileName">
                <td>{{ item.fileDate }}</td>
                <td class="text-wrap" style="max-inline-size: 280px;">{{ item.nama }}</td>
                <td>
                  <VChip size="small" :color="warnaAsal[item.asal] || 'secondary'" label>{{ item.asal }}</VChip>
                </td>
                <td>{{ item.fileSize }} MB</td>
                <td class="text-center">
                  <VBtn size="small" color="success" class="me-2" :loading="loadingUnduh[item.fileName]"
                    :disabled="loadingUnduh[item.fileName]" @click="unduhBackup(item.fileName)">
                    <VIcon start icon="tabler-download" />
                    Unduh
                  </VBtn>
                  <VBtn size="small" color="warning" class="me-2" @click="bukaRestore(item.fileName)">
                    <VIcon start icon="tabler-restore" />
                    Restore
                  </VBtn>
                  <VBtn size="small" color="error" :loading="menghapus && berkasHapus?.fileName === item.fileName"
                    :disabled="menghapus" @click="hapusFile(item)">
                    <VIcon start icon="tabler-trash" />
                    Hapus
                  </VBtn>
                </td>
              </tr>
            </template>
            <template v-else>
              <tr>
                <td class="text-center" colspan="5">Tidak ada data untuk ditampilkan</td>
              </tr>
            </template>
          </tbody>
        </VTable>
      </template>
    </VCard>
    <VCard class="mb-6">
      <VCardItem class="pb-6">
        <VCardTitle>Restore Database</VCardTitle>
      </VCardItem>
      <VDivider />
      <VCardText>
        <p class="mb-2">Dua cara memulihkan database:</p>
        <ol class="mb-4" style="margin-inline-start: 20px;">
          <li>Pilih berkas dari daftar di atas, lalu klik tombol <strong>Restore</strong>.</li>
          <li>Atau unggah berkas backup (.zip, maks. {{ ukuranMB(batasBerkas) }} MB) di bawah ini. Berkas diperiksa
            dulu, lalu muncul di daftar dengan asal <em>Unggahan</em>.</li>
        </ol>
        <VAlert color="warning" variant="tonal" class="mb-4" density="compact">
          Restore MENGGANTI seluruh isi database. Database sekarang otomatis dibackup dulu, dan bila restore gagal di
          tengah jalan semua perubahan dibatalkan (database tetap seperti semula). Ragu? Pakai tombol
          <strong>Uji Restore</strong> dulu: dijalankan penuh lalu dibatalkan, tidak ada yang berubah.
        </VAlert>
        <VFileInput v-model="form.zip_file" :error-messages="errors.zip_file" accept=".zip" :disabled="uploading"
          :label="`Unggah Berkas Backup Database (.zip) — maks. ${ukuranMB(batasBerkas)} MB`"
          @update:model-value="uploadFile" />
        <template v-if="uploading">
          <VProgressLinear :model-value="progress" :indeterminate="progress >= 100" color="primary" height="20" rounded
            class="mt-4">
            <strong>{{ progress }}%</strong>
          </VProgressLinear>
          <p class="mt-2 text-sm">{{ tahapUnggah }} ... Jangan tutup halaman ini sampai selesai.</p>
        </template>
        <VAlert v-if="galatUnggah?.saran?.length" color="error" variant="tonal" class="mt-4" density="compact">
          <div class="font-weight-medium mb-1">Yang bisa dilakukan:</div>
          <ol style="margin-inline-start: 20px;">
            <li v-for="(s, i) in galatUnggah.saran" :key="i">{{ s }}</li>
          </ol>
        </VAlert>
        <VAlert v-if="hasilUnggah" :color="masalahUnggah.length ? 'warning' : 'success'" variant="tonal" class="mt-4">
          <div class="mb-2"><strong>{{ hasilUnggah.nama }}</strong> diunggah
            {{ masalahUnggah.length ? 'tetapi TIDAK COCOK dengan server database ini:' : 'dan layak dipulihkan.' }}</div>
          <ul v-if="masalahUnggah.length" class="mb-2" style="margin-inline-start: 20px;">
            <li v-for="(m, i) in masalahUnggah" :key="i">{{ m }}</li>
          </ul>
          <div>Dibuat: {{ hasilUnggah.dibuat }} ({{ hasilUnggah.pembuat }})</div>
          <div>Isi: {{ hasilUnggah.tabel }} tabel, {{ Number(hasilUnggah.baris).toLocaleString('id-ID') }} baris data
            <template v-if="hasilUnggah.db_asal"> — dari database <code>{{ hasilUnggah.db_asal }}</code></template></div>
          <VBtn class="mt-3" color="warning" prepend-icon="tabler-restore" @click="bukaRestore(hasilUnggah.fileName)">
            Restore berkas ini
          </VBtn>
        </VAlert>
      </VCardText>
      <VDivider />
      <VCardText>
        <p class="mb-1">Restore lewat CMD/SSH (bila halaman ini tidak bisa dipakai):</p>
        <ul style="margin-inline-start: 20px;">
          <li><code>cd {{ basePath }}</code></li>
          <li><code>php artisan app:restore-backup</code> — pilih berkas dari daftar, ketik <code>yes</code></li>
          <li><code>php artisan app:restore-backup --uji</code> — uji saja, database tidak berubah</li>
        </ul>
      </VCardText>
    </VCard>

    <!-- Dialog restore -->
    <VDialog v-model="dialogRestore" max-width="760" persistent scrollable>
      <VCard>
        <VCardItem>
          <VCardTitle>{{ modeUji && tahapDialog !== 'konfirmasi' ? 'Uji Restore Database' : 'Restore Database' }}</VCardTitle>
          <VCardSubtitle>{{ berkasRestore }}</VCardSubtitle>
        </VCardItem>
        <VDivider />

        <!-- 1. Konfirmasi -->
        <VCardText v-if="tahapDialog === 'konfirmasi'">
          <div v-if="memeriksa" class="text-center py-6">
            <VProgressCircular indeterminate color="primary" class="mb-3" />
            <div>Memeriksa isi berkas & server database ...</div>
          </div>
          <template v-else-if="galatPeriksa">
            <VAlert color="error" variant="tonal" class="mb-4">
              <h4 class="text-h6 mb-1">{{ galatPeriksa.judul }}</h4>
              <div>{{ galatPeriksa.penjelasan }}</div>
              <VChip size="small" color="success" class="mt-2" prepend-icon="tabler-shield-check">Database tidak berubah</VChip>
            </VAlert>
            <div v-if="galatPeriksa.saran?.length" class="mb-4">
              <div class="font-weight-medium mb-1">Yang bisa dilakukan:</div>
              <ol style="margin-inline-start: 20px;">
                <li v-for="(s, i) in galatPeriksa.saran" :key="i">{{ s }}</li>
              </ol>
            </div>
            <VExpansionPanels v-if="galatPeriksa.teknis" variant="accordion">
              <VExpansionPanel title="Detail teknis (untuk teknisi)">
                <VExpansionPanelText>
                  <pre class="text-sm" style="white-space: pre-wrap; word-break: break-word;">{{ galatPeriksa.teknis }}</pre>
                  <VBtn size="small" variant="tonal" class="mt-2" prepend-icon="tabler-copy" @click="salinTeknis(galatPeriksa)">
                    {{ tersalin ? 'Tersalin' : 'Salin detail' }}
                  </VBtn>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
          </template>
          <template v-else-if="infoRestore">
            <div class="text-overline mb-1">Berkas backup</div>
            <VTable density="compact" class="mb-4">
              <tbody>
                <tr><td style="inline-size: 180px;">Isi</td><td>{{ infoRestore.tabel }} tabel, {{ Number(infoRestore.baris).toLocaleString('id-ID') }} baris data ({{ ukuranMB(infoRestore.ukuran_zip) }} MB)</td></tr>
                <tr><td>Dibuat</td><td>{{ infoRestore.dibuat }} ({{ infoRestore.pembuat }})</td></tr>
                <tr v-if="infoRestore.db_asal"><td>Database asal</td><td><code>{{ infoRestore.db_asal }}</code></td></tr>
              </tbody>
            </VTable>

            <div class="text-overline mb-1">Database tujuan (akan diganti seluruh isinya)</div>
            <VTable density="compact" class="mb-4">
              <tbody>
                <tr><td style="inline-size: 180px;">Database</td><td><code>{{ serverRestore?.database || db.database }}</code></td></tr>
                <tr v-if="serverRestore">
                  <td>Server</td>
                  <td>
                    PostgreSQL {{ serverRestore.versi }}
                    <VChip v-if="!masalahRestore.length" size="x-small" color="success" class="ms-2" label>cocok</VChip>
                    <VChip v-else size="x-small" color="error" class="ms-2" label>tidak cocok</VChip>
                  </td>
                </tr>
              </tbody>
            </VTable>
            <VAlert v-if="masalahRestore.length" color="error" variant="tonal" class="mb-4">
              <h4 class="text-h6 mb-1">Berkas ini tidak bisa di-restore ke server ini</h4>
              <ul style="margin-inline-start: 20px;">
                <li v-for="(m, i) in masalahRestore" :key="i">{{ m }}</li>
              </ul>
              <div class="mt-2">Perbarui PostgreSQL di server ini, atau pakai berkas backup dari server dengan versi
                yang sama. Database tidak diubah.</div>
            </VAlert>

            <template v-else>
              <VAlert :color="backupBaru ? 'info' : 'warning'" variant="tonal" class="mb-4">
                <template v-if="backupTerakhir">
                  Backup terakhir database ini: <strong>{{ formatWaktu(backupTerakhir.waktu) }}</strong>
                  ({{ selisih(backupTerakhir.waktu) }}, {{ backupTerakhir.asal }}).
                </template>
                <template v-else>Database ini <strong>belum pernah dibackup</strong>.</template>
                <div v-if="!backupBaru" class="mt-1">
                  Data yang diinput setelah backup itu akan hilang bila tidak dibackup sekarang — biarkan pilihan di
                  bawah tetap dicentang.
                </div>
              </VAlert>

              <VCheckbox v-model="backupDulu" color="primary" class="mb-2"
                label="Backup database sekarang dulu sebelum restore (disarankan)" />
              <VAlert v-if="!backupDulu" color="error" variant="tonal" class="mb-4" density="compact">
                Tanpa backup, data sekarang TIDAK bisa dikembalikan setelah restore berhasil.
              </VAlert>

              <VAlert color="info" variant="tonal" class="mb-4" density="compact">
                <strong>Uji Restore</strong> menjalankan seluruh proses lalu membatalkannya: memastikan berkas ini
                bisa dipulihkan tanpa mengubah apa pun. Aplikasi tidak bisa dipakai selama uji (beberapa detik sampai
                beberapa menit).
              </VAlert>
              <VAlert color="error" variant="tonal" class="mb-4" density="compact">
                <strong>Restore Sekarang</strong> mengganti seluruh isi database dengan isi berkas ini. Data yang dibuat
                setelah {{ infoRestore.dibuat }} hilang. Selama restore aplikasi tidak bisa dipakai, dan semua pengguna
                harus login ulang sesudahnya.
              </VAlert>
              <AppTextField v-model="ketikKonfirmasi" label="Ketik RESTORE untuk Restore Sekarang" placeholder="RESTORE"
                autocomplete="off" @keyup.enter="mulaiRestore(false)" />
            </template>
          </template>
        </VCardText>

        <!-- 2. Progres -->
        <VCardText v-else-if="tahapDialog === 'progres' && statusRestore">
          <div class="d-flex flex-wrap gap-2 mb-4">
            <VChip v-for="t in daftarTahap" :key="t.kunci" size="small" label :color="warnaTahap(t.kunci)"
              :variant="warnaTahap(t.kunci) === 'secondary' ? 'outlined' : 'tonal'">
              {{ t.label }}
            </VChip>
          </div>
          <VProgressLinear :model-value="statusRestore.persen" color="primary" height="22" rounded class="mb-3">
            <strong>{{ statusRestore.persen }}%</strong>
          </VProgressLinear>
          <div class="mb-3">{{ statusRestore.pesan }}</div>
          <VAlert color="info" variant="tonal" density="compact" class="mb-3">
            Jangan matikan server. Menutup halaman ini tidak menghentikan proses. Bila gagal di tengah jalan, semua
            perubahan dibatalkan otomatis.
          </VAlert>
          <ul v-if="statusRestore.langkah?.length" class="text-sm" style="margin-inline-start: 20px; max-block-size: 180px; overflow: auto;">
            <li v-for="(l, i) in statusRestore.langkah" :key="i">{{ l.waktu }} — {{ l.teks }}</li>
          </ul>
        </VCardText>

        <!-- 3. Hasil -->
        <VCardText v-else-if="tahapDialog === 'hasil' && statusRestore">
          <VAlert :color="statusRestore.status === 'berhasil' ? 'success' : 'error'" variant="tonal" class="mb-4">
            <h4 class="text-h6 mb-1">{{ judulHasil }}</h4>
            <div v-if="statusRestore.status === 'berhasil'">{{ statusRestore.pesan }}</div>
            <div v-else-if="galat">{{ galat.penjelasan }}</div>
            <div v-else style="white-space: pre-line;">{{ statusRestore.pesan }}</div>
            <div v-if="statusRestore.status !== 'berhasil'" class="mt-2">
              <VChip v-if="galat && galat.berubah" size="small" color="warning" prepend-icon="tabler-alert-triangle">
                Database sudah diganti — hanya penyesuaian sesudahnya yang gagal
              </VChip>
              <VChip v-else size="small" color="success" prepend-icon="tabler-shield-check">
                Database tidak berubah (dibatalkan otomatis)
              </VChip>
            </div>
          </VAlert>
          <div v-if="statusRestore.status !== 'berhasil' && galat?.saran?.length" class="mb-4">
            <div class="font-weight-medium mb-1">Yang bisa dilakukan:</div>
            <ol style="margin-inline-start: 20px;">
              <li v-for="(s, i) in galat.saran" :key="i">{{ s }}</li>
            </ol>
          </div>
          <VAlert v-if="statusRestore.peringatan" color="warning" variant="tonal" class="mb-4">
            {{ statusRestore.peringatan }}
          </VAlert>
          <VAlert v-if="statusRestore.cadangan" color="info" variant="tonal" class="mb-4" density="compact">
            Database sebelum restore tersimpan sebagai <strong>{{ statusRestore.cadangan }}</strong> (asal "Sebelum
            restore" di daftar). Pakai berkas itu untuk mengembalikan bila perlu.
          </VAlert>
          <VExpansionPanels variant="accordion" class="mb-2">
            <VExpansionPanel v-if="galat?.teknis" title="Detail teknis (untuk teknisi)">
              <VExpansionPanelText>
                <pre class="text-sm" style="white-space: pre-wrap; word-break: break-word;">{{ galat.teknis }}</pre>
                <VBtn size="small" variant="tonal" class="mt-2" prepend-icon="tabler-copy" @click="salinTeknis(galat)">
                  {{ tersalin ? 'Tersalin' : 'Salin detail' }}
                </VBtn>
              </VExpansionPanelText>
            </VExpansionPanel>
            <VExpansionPanel v-if="statusRestore.langkah?.length" title="Riwayat langkah">
              <VExpansionPanelText>
                <ul class="text-sm" style="margin-inline-start: 20px;">
                  <li v-for="(l, i) in statusRestore.langkah" :key="i">{{ l.waktu }} — {{ l.teks }}</li>
                </ul>
              </VExpansionPanelText>
            </VExpansionPanel>
          </VExpansionPanels>
        </VCardText>

        <VDivider />
        <VCardActions class="pa-4 flex-wrap gap-2">
          <VSpacer />
          <template v-if="tahapDialog === 'konfirmasi'">
            <VBtn variant="tonal" color="secondary" @click="dialogRestore = false">Batal</VBtn>
            <template v-if="infoRestore && !masalahRestore.length">
              <VBtn color="info" variant="tonal" :disabled="!bisaUji" prepend-icon="tabler-test-pipe"
                @click="mulaiRestore(true)">
                Uji Restore (tidak menyimpan)
              </VBtn>
              <VBtn color="error" variant="elevated" :disabled="!bisaRestore" :loading="mengirim" prepend-icon="tabler-restore"
                @click="mulaiRestore(false)">
                Restore Sekarang
              </VBtn>
            </template>
          </template>
          <template v-else-if="tahapDialog === 'hasil'">
            <VBtn v-if="statusRestore?.status === 'berhasil' && !statusRestore?.uji" color="primary" variant="elevated"
              @click="loginUlang">
              Login Ulang
            </VBtn>
            <template v-else>
              <VBtn variant="tonal" color="secondary" @click="tutupRestore">Tutup</VBtn>
              <VBtn v-if="statusRestore?.uji && statusRestore?.status === 'berhasil'" color="error" variant="elevated"
                prepend-icon="tabler-restore" @click="ulangiDariKonfirmasi">
                Lanjut Restore Sungguhan
              </VBtn>
            </template>
          </template>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Dialog hapus -->
    <VDialog v-model="dialogHapus" max-width="480" :persistent="menghapus">
      <VCard>
        <VCardItem>
          <VCardTitle>Hapus berkas backup?</VCardTitle>
        </VCardItem>
        <VCardText>
          <div class="mb-2"><strong>{{ berkasHapus?.nama }}</strong></div>
          <div class="mb-2 text-sm">{{ berkasHapus?.fileDate }} — {{ berkasHapus?.fileSize }} MB — {{ berkasHapus?.asal }}</div>
          Berkas yang dihapus tidak bisa dikembalikan.
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" :disabled="menghapus" @click="dialogHapus = false">Batal</VBtn>
          <VBtn color="error" variant="elevated" :loading="menghapus" prepend-icon="tabler-trash" @click="konfirmasiHapus">
            Hapus
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar.tampil" :color="snackbar.warna" location="top end" :timeout="4000">
      {{ snackbar.teks }}
    </VSnackbar>
  </section>
</template>
