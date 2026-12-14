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
onBeforeUnmount(() => hentikanPantau())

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
  } catch (error) {
    console.error(error);
  } finally {
    loadingBody.value = false;
  }
}
const prosesBackup = async () => {
  btnLoading.value = true
  await $api('/setting/proses-backup', {
    method: 'POST',
    body: { semester_id: $semester.semester_id },
    onResponse({ response }) {
      let getData = response._data
      data.value = getData
      btnLoading.value = false
      fetchData()
    }
  })
}

// ---------------------------------------------------------------- Unggah berkas
const form = ref({
  zip_file: null,
})
const errors = ref({
  zip_file: null,
})
const uploading = ref(false);
const progress = ref(0);
const hasilUnggah = ref(null)
const ukuranMB = byte => (byte / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 })
const uploadFile = async () => {
  const berkas = Array.isArray(form.value.zip_file) ? form.value.zip_file[0] : form.value.zip_file
  if (!berkas) return
  errors.value.zip_file = null
  hasilUnggah.value = null
  if (batasUnggah.value && berkas.size > batasUnggah.value) {
    errors.value.zip_file = `Ukuran berkas ${ukuranMB(berkas.size)} MB melebihi batas unggah server (${ukuranMB(batasUnggah.value)} MB). `
      + `Salin berkas ke folder ${basePath.value}/storage/app/private/${folder.value}/ lalu muat ulang halaman ini.`
    form.value.zip_file = null
    return
  }
  uploading.value = true;
  progress.value = 0
  const formData = new FormData();
  formData.append("zip_file", berkas);
  formData.append("semester_id", $semester.semester_id);
  try {
    const res = await $api('/setting/upload-restore', {
      method: 'POST',
      body: formData,
    })
    hasilUnggah.value = res.info
  } catch (error) {
    const r = error?.response
    errors.value.zip_file = r?._data?.errors?.zip_file?.[0] || r?._data?.message
      || (r?.status === 413 ? `Berkas melebihi batas unggah server (${ukuranMB(batasUnggah.value)} MB).` : 'Berkas gagal diunggah.')
  } finally {
    form.value.zip_file = null
    uploading.value = false
    await fetchData();
  }
}

// ---------------------------------------------------------------- Unduh / hapus
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const notif = ref({
  color: '',
  title: '',
  text: '',
})
const loadings = ref([])
// Unduh lewat API (wajib login Admin) — dulu tautan langsung /downloads/backup/... terbuka tanpa login.
const loadingUnduh = ref([])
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
    notif.value = { color: 'error', title: 'Gagal!', text: 'Berkas backup gagal diunduh.' }
    isNotifVisible.value = true
    isConfirmDialogVisible.value = true
  } finally {
    loadingUnduh.value[file] = false
  }
}
const fileToDelete = ref()
const hapusFile = async (file) => {
  fileToDelete.value = file
  isConfirmDialogVisible.value = true
}
const confirmDialog = async () => {
  loadings.value[fileToDelete.value] = true
  await $api('/setting/hapus-file', {
    method: 'POST',
    body: {
      zip_file: fileToDelete.value,
      semester_id: $semester.semester_id,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      loadings.value[fileToDelete.value] = false
      notif.value = getData
      isNotifVisible.value = true
    }
  })
}
const confirmClose = async () => {
  isNotifVisible.value = false
  setTimeout(() => {
    notif.value = {
      color: '',
      title: '',
      text: '',
    }
  }, 300)
  await fetchData();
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
const galatPeriksa = ref(null)
const memeriksa = ref(false)
const backupDulu = ref(true)
const ketikKonfirmasi = ref('')
const statusRestore = ref(null)
const mengirim = ref(false)

const bukaRestore = async (fileName) => {
  berkasRestore.value = fileName.split('/').pop()
  infoRestore.value = null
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
  } catch (error) {
    galatPeriksa.value = error?.response?._data?.message || 'Berkas tidak bisa diperiksa.'
  } finally {
    memeriksa.value = false
  }
}
const bisaRestore = computed(() => infoRestore.value && ketikKonfirmasi.value === 'RESTORE' && !mengirim.value)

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
const mulaiRestore = async () => {
  if (!bisaRestore.value) return
  const id = idAcak()
  mengirim.value = true
  tahapDialog.value = 'progres'
  statusRestore.value = { status: 'berjalan', persen: 0, pesan: 'Memulai restore ...', langkah: [], tahap: 'mulai' }
  pantau(id)
  try {
    // Respons datang setelah restore selesai; bila koneksi terputus (batas waktu server), progres tetap dari pemantau.
    const res = await $api('/setting/proses-restore', {
      method: 'POST',
      body: {
        id,
        berkas: berkasRestore.value,
        konfirmasi: ketikKonfirmasi.value,
        backup_dulu: backupDulu.value,
        semester_id: $semester.semester_id,
      },
    })
    terapkanStatus(res)
  } catch (error) {
    const r = error?.response
    if (r && r.status >= 400 && r.status < 500) {
      hentikanPantau()
      terapkanStatus({ status: 'gagal', pesan: (r._data?.message || 'Restore ditolak server.') + '\nDatabase TIDAK diubah.', langkah: [] })
    }
  } finally {
    mengirim.value = false
  }
}
const daftarTahap = [
  { kunci: 'periksa', label: 'Periksa berkas' },
  { kunci: 'backup', label: 'Backup dulu' },
  { kunci: 'impor', label: 'Ganti isi database' },
  { kunci: 'update', label: 'Penyesuaian versi' },
]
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
            <VAlert :color="data.exitCode ? 'error' : 'success'" variant="tonal">
              <h2 class="mt-4 mb-4">{{ data.message }}</h2>
              <ul>
                <li v-for="output in data.output">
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
                  <VBtn size="small" color="error" @click="hapusFile(item.fileName)" :loading="loadings[item.fileName]"
                    :disabled="loadings[item.fileName]">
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
          <li>Atau unggah berkas backup (.zip) di bawah ini. Berkas diperiksa dulu, lalu muncul di daftar dengan asal
            <em>Unggahan</em>.</li>
        </ol>
        <VAlert color="warning" variant="tonal" class="mb-4" density="compact">
          Restore MENGGANTI seluruh isi database. Database sekarang otomatis dibackup dulu, dan bila restore gagal di
          tengah jalan semua perubahan dibatalkan (database tetap seperti semula).
        </VAlert>
        <VFileInput v-model="form.zip_file" :error-messages="errors.zip_file" accept=".zip" :disabled="uploading"
          :label="`Unggah Berkas Backup Database (.zip)${batasUnggah ? ' — maks. ' + ukuranMB(batasUnggah) + ' MB' : ''}`"
          @update:model-value="uploadFile" />
        <VProgressLinear v-if="uploading" indeterminate color="primary" height="8" class="mt-4" />
        <p v-if="uploading" class="mt-2 text-sm">Mengunggah & memeriksa berkas ...</p>
        <VAlert v-if="hasilUnggah" color="success" variant="tonal" class="mt-4">
          <div class="mb-2"><strong>{{ hasilUnggah.nama }}</strong> diunggah dan layak dipulihkan.</div>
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
        </ul>
      </VCardText>
    </VCard>

    <VDialog v-model="dialogRestore" max-width="720" persistent>
      <VCard>
        <VCardItem>
          <VCardTitle>Restore Database</VCardTitle>
          <VCardSubtitle>{{ berkasRestore }}</VCardSubtitle>
        </VCardItem>
        <VDivider />

        <!-- 1. Konfirmasi -->
        <VCardText v-if="tahapDialog === 'konfirmasi'">
          <div v-if="memeriksa" class="text-center py-6">
            <VProgressCircular indeterminate color="primary" class="mb-3" />
            <div>Memeriksa isi berkas ...</div>
          </div>
          <VAlert v-else-if="galatPeriksa" color="error" variant="tonal">
            <strong>Berkas tidak bisa dipakai untuk restore.</strong>
            <div class="mt-2" style="white-space: pre-line;">{{ galatPeriksa }}</div>
          </VAlert>
          <template v-else-if="infoRestore">
            <VTable density="compact" class="mb-4">
              <tbody>
                <tr><td style="inline-size: 180px;">Isi berkas</td><td>{{ infoRestore.tabel }} tabel, {{ Number(infoRestore.baris).toLocaleString('id-ID') }} baris data</td></tr>
                <tr><td>Dibuat</td><td>{{ infoRestore.dibuat }} ({{ infoRestore.pembuat }})</td></tr>
                <tr v-if="infoRestore.db_asal"><td>Database asal</td><td><code>{{ infoRestore.db_asal }}</code></td></tr>
                <tr><td>Akan menggantikan</td><td>database <code>{{ db.database }}</code> (seluruh isinya)</td></tr>
              </tbody>
            </VTable>

            <VAlert :color="backupBaru ? 'info' : 'warning'" variant="tonal" class="mb-4">
              <template v-if="backupTerakhir">
                Backup terakhir database ini: <strong>{{ formatWaktu(backupTerakhir.waktu) }}</strong>
                ({{ selisih(backupTerakhir.waktu) }}, {{ backupTerakhir.asal }}).
              </template>
              <template v-else>Database ini <strong>belum pernah dibackup</strong>.</template>
              <div v-if="!backupBaru" class="mt-1">
                Data yang diinput setelah backup itu akan hilang bila tidak dibackup sekarang — biarkan pilihan di bawah
                tetap dicentang.
              </div>
            </VAlert>

            <VCheckbox v-model="backupDulu" color="primary" class="mb-2"
              label="Backup database sekarang dulu sebelum restore (disarankan)" />
            <VAlert v-if="!backupDulu" color="error" variant="tonal" class="mb-4" density="compact">
              Tanpa backup, data sekarang TIDAK bisa dikembalikan setelah restore berhasil.
            </VAlert>

            <VAlert color="error" variant="tonal" class="mb-4" density="compact">
              Seluruh isi database diganti dengan isi berkas ini. Data yang dibuat setelah {{ infoRestore.dibuat }}
              hilang. Selama restore aplikasi tidak bisa dipakai, dan semua pengguna harus login ulang sesudahnya.
            </VAlert>
            <AppTextField v-model="ketikKonfirmasi" label="Ketik RESTORE untuk melanjutkan" placeholder="RESTORE"
              autocomplete="off" @keyup.enter="mulaiRestore" />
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
            Jangan matikan server. Menutup halaman ini tidak menghentikan restore. Bila gagal di tengah jalan, semua
            perubahan dibatalkan otomatis.
          </VAlert>
          <ul v-if="statusRestore.langkah?.length" class="text-sm" style="margin-inline-start: 20px; max-block-size: 180px; overflow: auto;">
            <li v-for="(l, i) in statusRestore.langkah" :key="i">{{ l.waktu }} — {{ l.teks }}</li>
          </ul>
        </VCardText>

        <!-- 3. Hasil -->
        <VCardText v-else-if="tahapDialog === 'hasil' && statusRestore">
          <VAlert :color="statusRestore.status === 'berhasil' ? 'success' : 'error'" variant="tonal" class="mb-4">
            <h3 class="mb-2">{{ statusRestore.status === 'berhasil' ? 'Restore berhasil' : (statusRestore.status === 'terhenti' ? 'Restore terhenti' : 'Restore gagal') }}</h3>
            <div style="white-space: pre-line;">{{ statusRestore.pesan }}</div>
          </VAlert>
          <VAlert v-if="statusRestore.peringatan" color="warning" variant="tonal" class="mb-4">
            {{ statusRestore.peringatan }}
          </VAlert>
          <VAlert v-if="statusRestore.cadangan" color="info" variant="tonal" class="mb-4" density="compact">
            Database sebelum restore tersimpan sebagai <strong>{{ statusRestore.cadangan }}</strong> (asal "Sebelum
            restore" di daftar). Pakai berkas itu untuk mengembalikan bila perlu.
          </VAlert>
          <ul v-if="statusRestore.langkah?.length" class="text-sm" style="margin-inline-start: 20px; max-block-size: 180px; overflow: auto;">
            <li v-for="(l, i) in statusRestore.langkah" :key="i">{{ l.waktu }} — {{ l.teks }}</li>
          </ul>
        </VCardText>

        <VDivider />
        <VCardActions class="pa-4">
          <VSpacer />
          <template v-if="tahapDialog === 'konfirmasi'">
            <VBtn variant="tonal" color="secondary" @click="dialogRestore = false">Batal</VBtn>
            <VBtn color="error" variant="elevated" :disabled="!bisaRestore" :loading="mengirim" prepend-icon="tabler-restore"
              @click="mulaiRestore">
              Restore Sekarang
            </VBtn>
          </template>
          <template v-else-if="tahapDialog === 'hasil'">
            <VBtn v-if="statusRestore?.status === 'berhasil'" color="primary" variant="elevated" @click="loginUlang">
              Login Ulang
            </VBtn>
            <VBtn v-else variant="tonal" color="secondary" @click="tutupRestore">Tutup</VBtn>
          </template>
        </VCardActions>
      </VCard>
    </VDialog>

    <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isNotifVisible"
      confirmation-question="Apakah Anda yakin?" confirmation-text="Tindakan ini tidak dapat dikembalikan!"
      :confirm-color="notif.color" :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDialog"
      @close="confirmClose" />
  </section>
</template>
