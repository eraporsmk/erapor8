<script setup>
/**
 * Sinkronisasi → Kirim Nilai ke Dapodik (versi baru). Backend: KirimNilaiDapodikController.
 * - Pengaturan koneksi tidak pernah dikosongkan saat tes gagal; galat Dapodik + saran + IP server ditampilkan.
 * - Status per kelas: Belum dikirim / Ada perubahan (→ Kirim Ulang) / Terkirim, dengan rincian per mapel & siswa.
 * - Pengiriman per mapel dengan progres; Kirim Ulang hanya mengirim nilai yang baru / berubah.
 * - Deskripsi capaian kompetensi ikut dikirim (diringkas ≤ 300 karakter); perubahan deskripsi juga terpantau.
 *   Admin bisa menyalakan/mematikan kirim deskripsi (CP) untuk semua kelas atau per kelas (bawaan: dikirim).
 * Halaman lama tetap ada di /sinkronisasi/kirim-nilai-dapodik-lama.
 */
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Kirim Nilai ke Dapodik',
  },
})

const pesanGalat = (error, cadangan) => error?.response?._data?.message || error?.data?.message || cadangan

// ── Data utama ────────────────────────────────────────────────────────────────────────────────────────────────
const memuat = ref(true)
const data = ref(null)
const galatMuat = ref('')
const snackbar = ref({ tampil: false, warna: 'success', teks: '' })
const kabar = (teks, warna = 'success') => { snackbar.value = { tampil: true, warna, teks } }

const muat = async () => {
  memuat.value = true
  galatMuat.value = ''
  try {
    data.value = await $api('/kirim-nilai-dapodik', { query: { semester_id: $semester.semester_id } })
  } catch (error) {
    galatMuat.value = pesanGalat(error, 'Data kiriman nilai gagal dimuat.')
  } finally {
    memuat.value = false
  }
}

// ── Koneksi Dapodik ───────────────────────────────────────────────────────────────────────────────────────────
const form = ref({ url_dapodik: '', token_dapodik: '' })
const tersimpan = computed(() => data.value?.koneksi || {})
const adaPengaturan = computed(() => !!(tersimpan.value.url_dapodik && tersimpan.value.token_dapodik))
const bukaPengaturan = ref(false)
const tampilToken = ref(false)
const mengecek = ref(false)
const hasilTes = ref(null) // jawaban terakhir dari cek-koneksi
const galatIsian = ref({})
const statusKoneksi = computed(() => {
  if (mengecek.value) return { warna: 'info', teks: 'Mengecek koneksi…', ikon: 'tabler-loader-2' }
  if (!adaPengaturan.value) return { warna: 'secondary', teks: 'Belum diatur', ikon: 'tabler-plug-off' }
  if (!hasilTes.value) return { warna: 'secondary', teks: 'Belum dites', ikon: 'tabler-plug' }
  if (hasilTes.value.ok) return { warna: 'success', teks: `Terhubung · ${hasilTes.value.sekolah?.nama || 'Dapodik'}`, ikon: 'tabler-plug-connected' }

  return { warna: 'error', teks: 'Koneksi gagal', ikon: 'tabler-plug-x' }
})

const isiFormDariSimpanan = () => {
  form.value = { url_dapodik: tersimpan.value.url_dapodik || '', token_dapodik: tersimpan.value.token_dapodik || '' }
}

/** simpan=false dipakai saat halaman dibuka: hanya memeriksa pengaturan tersimpan. Isian TIDAK pernah dikosongkan. */
const tesKoneksi = async (simpan = true) => {
  mengecek.value = true
  galatIsian.value = {}
  const body = simpan ? form.value : tersimpan.value
  try {
    const res = await $api('/kirim-nilai-dapodik/cek-koneksi', {
      method: 'POST',
      body: { ...body, simpan, semester_id: $semester.semester_id },
    })
    hasilTes.value = res
    galatIsian.value = res.galat_isian || {}
    if (res.ok && simpan) {
      form.value.url_dapodik = res.url_dapodik
      bukaPengaturan.value = false
      kabar('Koneksi berhasil, pengaturan disimpan.')
      await muat()
    } else if (!res.ok && simpan) {
      bukaPengaturan.value = true
    }
  } catch (error) {
    hasilTes.value = { ok: false, judul: 'Gagal mengecek koneksi', pesan: pesanGalat(error, 'Server e-Rapor tidak menjawab.') }
  } finally {
    mengecek.value = false
  }
}

const ubahPengaturan = () => {
  if (!bukaPengaturan.value) isiFormDariSimpanan()
  bukaPengaturan.value = !bukaPengaturan.value
}

const batalUbah = () => {
  isiFormDariSimpanan()
  galatIsian.value = {}
  bukaPengaturan.value = false
}

const salin = async teks => {
  try {
    await navigator.clipboard.writeText(teks)
    kabar('Disalin.')
  } catch {
    kabar('Tidak bisa menyalin otomatis.', 'error')
  }
}

onMounted(async () => {
  await muat()
  isiFormDariSimpanan()
  if (adaPengaturan.value) tesKoneksi(false)
  else bukaPengaturan.value = true
})

// ── Daftar kelas ──────────────────────────────────────────────────────────────────────────────────────────────
const gayaStatus = {
  belum: { warna: 'error', teks: 'Belum dikirim', ikon: 'tabler-cloud-off' },
  berubah: { warna: 'warning', teks: 'Ada perubahan', ikon: 'tabler-refresh-alert' },
  lama: { warna: 'info', teks: 'Terkirim (cara lama)', ikon: 'tabler-history' },
  terkirim: { warna: 'success', teks: 'Terkirim', ikon: 'tabler-circle-check' },
  tanpa_nilai: { warna: 'secondary', teks: 'Belum ada nilai', ikon: 'tabler-file-off' },
  tanpa_mapel: { warna: 'secondary', teks: 'Belum ada mapel', ikon: 'tabler-books-off' },
}
const perluKirim = r => ['belum', 'berubah', 'lama'].includes(r.status)
const jumlahPerubahan = r => r.nilai_baru + r.nilai_berubah + (r.deskripsi_berubah || 0)
const persen = (a, b) => (b ? Math.round((a / b) * 100) : 0)

const saring = ref('semua')
const cari = ref('')
const tingkat = ref(null)
const pilihanTingkat = computed(() => [...new Set((data.value?.rombel || []).map(r => r.tingkat))].sort((a, b) => a - b)
  .map(t => ({ title: `Kelas ${t}`, value: t })))
const daftarRombel = computed(() => {
  const q = cari.value.trim().toLowerCase()

  return (data.value?.rombel || []).filter(r =>
    (saring.value === 'semua'
      || (saring.value === 'perlu' && perluKirim(r))
      || (saring.value === 'ubah' && ['berubah', 'lama'].includes(r.status))
      || r.status === saring.value)
    && (!tingkat.value || r.tingkat === tingkat.value)
    && (!q || r.nama.toLowerCase().includes(q) || r.wali_kelas.toLowerCase().includes(q)))
})
const jumlahPerlu = computed(() => (data.value?.rombel || []).filter(perluKirim).length)

// ── Kirim deskripsi (CP): sakelar semua kelas + per kelas ─────────────────────────────────────────────────────
const mengaturCp = ref(false)
// true = semua kelas aktif, false = semua mati, null = campuran (sakelar utama tampil setengah).
const cpSemua = computed(() => {
  const r = data.value?.rombel || []
  const aktif = r.filter(x => x.kirim_deskripsi).length
  if (!r.length || aktif === r.length) return true

  return aktif === 0 ? false : null
})
const konfirmasiCp = ref({ tampil: false, aktif: true })
const aturCp = async (body, aktif) => {
  mengaturCp.value = true
  try {
    const res = await $api('/kirim-nilai-dapodik/opsi-deskripsi', {
      method: 'POST',
      body: { ...body, aktif, semester_id: $semester.semester_id },
    })
    kabar(res.message)
  } catch (error) {
    kabar(pesanGalat(error, 'Pengaturan CP gagal disimpan.'), 'error')
  } finally {
    mengaturCp.value = false
  }
  await muat()
  if (rincian.value.tampil) {
    rincian.value.rombel = data.value?.rombel.find(x => x.rombongan_belajar_id === rincian.value.rombel.rombongan_belajar_id) || rincian.value.rombel
    await muatRincian()
  }
}
const aturCpKelas = (r, aktif) => {
  r.kirim_deskripsi = aktif
  aturCp({ rombongan_belajar_id: [r.rombongan_belajar_id] }, aktif)
}
const aturCpSemua = async () => {
  konfirmasiCp.value.tampil = false
  await aturCp({ semua: 1 }, konfirmasiCp.value.aktif)
}

// ── Rincian kelas ─────────────────────────────────────────────────────────────────────────────────────────────
const rincian = ref({ tampil: false, memuat: false, rombel: null, data: null, buka: {} })
const muatRincian = async () => {
  rincian.value.memuat = true
  try {
    rincian.value.data = await $api('/kirim-nilai-dapodik/rombel', {
      query: { rombongan_belajar_id: rincian.value.rombel.rombongan_belajar_id, semester_id: $semester.semester_id },
    })
  } catch (error) {
    kabar(pesanGalat(error, 'Rincian kelas gagal dimuat.'), 'error')
  } finally {
    rincian.value.memuat = false
  }
}
const lihatRincian = async r => {
  rincian.value = { tampil: true, memuat: true, rombel: r, data: null, buka: {} }
  await muatRincian()
}
const adaRinci = m => m.berubah.length || m.baru.length || m.deskripsi?.length
const statusMapel = m => {
  if (!m.nilai_total) return { warna: 'secondary', teks: 'Tanpa nilai (tidak dikirim)' }
  if (!m.id_evaluasi) return { warna: 'error', teks: 'Belum dikirim' }
  if (!m.nilai_terkirim && !m.nilai_berubah) return { warna: 'error', teks: 'Belum dikirim' }
  if (m.nilai_baru || m.nilai_berubah || m.deskripsi_berubah) return { warna: 'warning', teks: 'Ada perubahan' }

  return { warna: 'success', teks: 'Terkirim' }
}

// ── Pengiriman (dengan progres) ───────────────────────────────────────────────────────────────────────────────
const proses = ref({ tampil: false, berjalan: false, berhenti: false, judul: '', kelas: [], galat: null })
const totalLangkah = computed(() => proses.value.kelas.reduce((s, k) => s + k.mapel.length, 0))
const langkahSelesai = computed(() => proses.value.kelas.reduce((s, k) => s + k.mapel.filter(m => m.status !== 'menunggu' && m.status !== 'proses').length, 0))
const ringkasProses = computed(() => {
  const semua = proses.value.kelas.flatMap(k => k.mapel)

  return {
    dikirim: semua.reduce((s, m) => s + (m.dikirim || 0), 0),
    gagal: semua.filter(m => m.status === 'gagal').length,
  }
})

const mulaiProses = judul => {
  proses.value = { tampil: true, berjalan: true, berhenti: false, judul, kelas: [], galat: null }
}

/** Satu kelas: siapkan mata evaluasi bila perlu, lalu kirim per mapel. Mengembalikan false bila harus berhenti. */
const kirimKelas = async (r, semua, hanyaMapel = null) => {
  const kelas = reactive({ nama: r.nama, tahap: 'Menyiapkan…', mapel: [] })
  proses.value.kelas.push(kelas)
  try {
    if (r.matev_kurang > 0) {
      kelas.tahap = 'Membuat mata evaluasi…'
      await $api('/sinkronisasi/matev-rapor', {
        method: 'POST',
        body: { rombongan_belajar_id: r.rombongan_belajar_id, nama_kelas: r.nama },
      })
    }
    kelas.tahap = 'Membaca daftar mapel…'
    const detail = await $api('/kirim-nilai-dapodik/rombel', {
      query: { rombongan_belajar_id: r.rombongan_belajar_id, semester_id: $semester.semester_id },
    })
    // Mapel tanpa nilai tidak dikirim (mata evaluasi kosong tidak berguna & sering ditolak Dapodik).
    const target = detail.mapel.filter(m => m.nilai_total > 0 && (hanyaMapel ? m.pembelajaran_id === hanyaMapel
      : semua || jumlahPerubahan(m) > 0))
    kelas.mapel = target.map(m => ({ id: m.pembelajaran_id, nama: m.nama, ada_matev: !!m.id_evaluasi, status: 'menunggu', dikirim: 0, deskripsi: 0, pesanDeskripsi: '', pesan: '' }))
    if (!kelas.mapel.length) {
      kelas.tahap = 'Tidak ada perubahan untuk dikirim.'

      return true
    }
    kelas.tahap = 'Mengirim…'
    for (const m of kelas.mapel) {
      if (proses.value.berhenti) {
        m.status = 'batal'
        continue
      }
      if (!m.ada_matev) {
        m.status = 'gagal'
        m.pesan = 'Mata evaluasi belum ada. Coba Generate ulang di halaman lama atau periksa mapping mapel.'
        continue
      }
      m.status = 'proses'
      try {
        // Server berhenti sendiri sebelum batas waktu PHP; selama masih ada sisa, panggil lagi. Mode semua
        // melanjutkan dari urutan "lewati"; mode perubahan otomatis melewati yang sudah terkirim.
        let res
        let lewati = 0
        let dikirim = 0
        do {
          res = await $api('/kirim-nilai-dapodik/kirim', {
            method: 'POST',
            body: { pembelajaran_id: m.id, semua, lewati, semester_id: $semester.semester_id },
          })
          lewati = res.lewati
          dikirim += res.dikirim
          m.deskripsi += res.deskripsi || 0
          if (res.pesan_deskripsi) m.pesanDeskripsi = res.pesan_deskripsi
          m.dikirim = dikirim
          if (res.sisa) m.pesan = `${dikirim} nilai terkirim, melanjutkan ${res.sisa} lagi…`
        } while (res.sisa > 0 && res.dikirim > 0 && !proses.value.berhenti)
        res.dikirim = dikirim
        m.dikirim = res.dikirim
        m.status = res.ok ? (res.dikirim ? 'ok' : 'lewat') : 'gagal'
        m.pesan = res.ok ? (res.dikirim ? `${res.dikirim} nilai terkirim${m.deskripsi ? ` (${m.deskripsi} dengan deskripsi)` : ''}` : 'Mata evaluasi terkirim, nilai tidak berubah')
          : `${res.dikirim} terkirim, ${res.gagal} gagal: ${res.pesan}`
        if (m.pesanDeskripsi) m.pesan += ` · ${m.pesanDeskripsi}`
        if (!res.ok && res.saran) proses.value.galat = { pesan: res.pesan, saran: res.saran }
        if (res.ok && res.sisa > 0) {
          m.status = 'batal'
          m.pesan = `${dikirim} nilai terkirim, ${res.sisa} belum (dihentikan). Klik Kirim Ulang untuk melanjutkan.`
        }
      } catch (error) {
        const info = error?.response?._data || error?.data || {}
        m.status = 'gagal'
        m.pesan = pesanGalat(error, 'Gagal mengirim.')
        proses.value.galat = { pesan: `${m.nama}: ${m.pesan}`, saran: info.saran, teknis: info.teknis }
        // jenis=mapel: hanya mapel ini yang ditolak (mis. sudah dihapus di Dapodik) → lanjut ke mapel berikutnya.
        // Selain itu (koneksi/IP/token) mapel berikutnya pasti gagal juga → berhenti.
        if (info.jenis !== 'mapel') proses.value.berhenti = true
      }
    }
    kelas.tahap = proses.value.berhenti ? 'Dihentikan.' : 'Selesai.'
  } catch (error) {
    kelas.tahap = pesanGalat(error, 'Gagal menyiapkan kelas ini.')
    proses.value.galat = { pesan: kelas.tahap }

    return false
  }

  return !proses.value.berhenti
}

const selesaiProses = async () => {
  proses.value.berjalan = false
  await muat()
  if (rincian.value.tampil) await muatRincian()
}

const kirimSatuKelas = async (r, semua = false) => {
  mulaiProses(`${semua ? 'Kirim ulang semua nilai' : jumlahPerubahan(r) && r.status !== 'belum' ? 'Kirim ulang perubahan' : 'Kirim nilai'} · ${r.nama}`)
  await kirimKelas(r, semua)
  await selesaiProses()
}

const kirimSatuMapel = async (r, m) => {
  mulaiProses(`Kirim ${m.nama} · ${r.nama}`)
  await kirimKelas(r, true, m.pembelajaran_id)
  await selesaiProses()
}

const konfirmasiSemua = ref(false)
const kirimSemuaKelas = async () => {
  konfirmasiSemua.value = false
  const antrean = (data.value?.rombel || []).filter(perluKirim)
  mulaiProses(`Kirim ${antrean.length} kelas yang belum / berubah`)
  for (const r of antrean) {
    if (!(await kirimKelas(r, false))) break
  }
  await selesaiProses()
}

const ikonLangkah = {
  menunggu: { ikon: 'tabler-clock', warna: 'secondary' },
  ok: { ikon: 'tabler-circle-check', warna: 'success' },
  lewat: { ikon: 'tabler-circle-check', warna: 'success' },
  gagal: { ikon: 'tabler-alert-circle', warna: 'error' },
  batal: { ikon: 'tabler-player-stop', warna: 'secondary' },
}
</script>

<template>
  <section>
    <!-- ═══ Koneksi ═══ -->
    <VCard class="mb-6">
      <VCardItem>
        <template #prepend>
          <VAvatar color="primary" variant="tonal" rounded size="44">
            <VIcon icon="tabler-cloud-upload" size="26" />
          </VAvatar>
        </template>
        <VCardTitle>Kirim Nilai ke Dapodik</VCardTitle>
        <VCardSubtitle class="text-wrap">
          {{ data?.semester || $semester.nama }} · nilai rapor dikirim ke Web Service Dapodik per mata pelajaran
        </VCardSubtitle>
        <template #append>
          <div class="d-flex align-center flex-wrap gap-2 justify-end">
            <VChip :color="statusKoneksi.warna" label :prepend-icon="statusKoneksi.ikon"
              :class="{ 'ikon-putar': mengecek }">
              {{ statusKoneksi.teks }}
            </VChip>
            <VBtn v-if="adaPengaturan" variant="tonal" size="small" prepend-icon="tabler-refresh" :loading="mengecek"
              @click="tesKoneksi(false)">
              Tes Ulang
            </VBtn>
            <VBtn variant="tonal" size="small" color="secondary" :prepend-icon="bukaPengaturan ? 'tabler-x' : 'tabler-settings'"
              @click="ubahPengaturan">
              {{ bukaPengaturan ? 'Tutup' : 'Pengaturan' }}
            </VBtn>
          </div>
        </template>
      </VCardItem>

      <!-- Hasil tes koneksi (gagal) saat panel pengaturan tertutup -->
      <VCardText v-if="hasilTes && !hasilTes.ok && !bukaPengaturan" class="pt-0">
        <VAlert type="error" variant="tonal" :title="hasilTes.judul">
          {{ hasilTes.pesan }}
          <template #append>
            <VBtn size="small" variant="text" color="error" @click="ubahPengaturan">Perbaiki</VBtn>
          </template>
        </VAlert>
      </VCardText>

      <VExpandTransition>
        <div v-show="bukaPengaturan">
          <VDivider />
          <VCardText>
            <VRow>
              <!-- Panduan -->
              <VCol cols="12" md="5">
                <div class="text-h6 mb-3">Cara menghubungkan</div>
                <div v-for="(l, i) in [
                  { judul: 'Daftarkan e-Rapor di Dapodik', isi: 'Buka Dapodik → Pengaturan → Web Service → Tambah. Isi Nama Aplikasi (bebas) dan IP Address server e-Rapor, lalu Simpan.' },
                  { judul: 'Salin token', isi: 'Pilih baris yang baru dibuat, klik Salin Token. Token dan IP harus dari baris yang sama.' },
                  { judul: 'Isi form & tes', isi: 'Isi URL Dapodik (dilihat dari server e-Rapor) dan tempel token, lalu klik Tes & Simpan.' },
                ]" :key="i" class="d-flex gap-3 mb-4">
                  <VAvatar size="28" color="primary" variant="tonal" class="flex-shrink-0 text-body-2 font-weight-bold">
                    {{ i + 1 }}
                  </VAvatar>
                  <div>
                    <div class="font-weight-medium text-high-emphasis">{{ l.judul }}</div>
                    <div class="text-body-2">{{ l.isi }}</div>
                  </div>
                </div>
                <VAlert variant="tonal" color="info" density="compact" icon="tabler-info-circle" class="text-body-2">
                  IP yang dicek Dapodik adalah IP <b>server e-Rapor</b>, bukan alamat yang Anda buka di browser.
                  Bila Dapodik terpasang di komputer yang sama dengan e-Rapor, pakai URL
                  <code>http://localhost:5774</code> dan IP <code>localhost</code>.
                </VAlert>
              </VCol>

              <!-- Form -->
              <VCol cols="12" md="7">
                <VForm @submit.prevent="tesKoneksi(true)">
                  <AppTextField v-model="form.url_dapodik" label="URL Dapodik" class="mb-4"
                    placeholder="http://localhost:5774" prepend-inner-icon="tabler-world"
                    hint="Contoh: http://localhost:5774 atau http://192.168.1.10:5774 — tanpa garis miring di akhir"
                    persistent-hint :error-messages="galatIsian.url_dapodik" autocomplete="off" />
                  <AppTextField v-model="form.token_dapodik" label="Token Web Service" class="mb-4"
                    placeholder="Tempel token dari Dapodik" prepend-inner-icon="tabler-key"
                    :type="tampilToken ? 'text' : 'password'"
                    :append-inner-icon="tampilToken ? 'tabler-eye-off' : 'tabler-eye'"
                    :error-messages="galatIsian.token_dapodik" autocomplete="off"
                    @click:append-inner="tampilToken = !tampilToken" />
                  <div class="d-flex flex-wrap gap-3">
                    <VBtn type="submit" :loading="mengecek" prepend-icon="tabler-plug-connected">Tes & Simpan</VBtn>
                    <VBtn v-if="adaPengaturan" variant="tonal" color="secondary" :disabled="mengecek" @click="batalUbah">
                      Batal
                    </VBtn>
                  </div>
                </VForm>

                <!-- Hasil tes -->
                <VAlert v-if="hasilTes" class="mt-5" variant="tonal" :type="hasilTes.ok ? 'success' : 'error'"
                  :title="hasilTes.judul">
                  <div>{{ hasilTes.pesan }}</div>
                  <ul v-if="!hasilTes.ok && hasilTes.saran?.length" class="mt-2 ps-4">
                    <li v-for="(s, i) in hasilTes.saran" :key="i" class="mb-1">{{ s }}</li>
                  </ul>
                  <div v-if="hasilTes.ip_server" class="mt-3 d-flex align-center flex-wrap gap-2">
                    <span class="text-body-2">IP server e-Rapor menuju Dapodik:</span>
                    <VChip size="small" label :color="hasilTes.ok ? 'success' : 'error'">{{ hasilTes.ip_server }}</VChip>
                    <VBtn size="x-small" variant="text" icon="tabler-copy" @click="salin(hasilTes.ip_server)" />
                  </div>
                  <details v-if="hasilTes.detail" class="mt-3 text-body-2">
                    <summary class="cursor-pointer">Rincian teknis</summary>
                    <div class="mt-2 rincian-teknis">
                      <div><b>URL dites:</b> {{ hasilTes.detail.url_tes }}</div>
                      <div v-if="hasilTes.detail.status_http"><b>Status HTTP:</b> {{ hasilTes.detail.status_http }}</div>
                      <div v-if="hasilTes.teknis"><b>Galat:</b> {{ hasilTes.teknis }}</div>
                      <div v-if="hasilTes.detail.cuplikan"><b>Jawaban Dapodik:</b> {{ hasilTes.detail.cuplikan }}</div>
                    </div>
                  </details>
                </VAlert>
              </VCol>
            </VRow>
          </VCardText>
        </div>
      </VExpandTransition>
    </VCard>

    <!-- ═══ Memuat / galat ═══ -->
    <VCard v-if="memuat && !data">
      <VCardText class="text-center py-10">
        <VProgressCircular :size="56" indeterminate color="primary" />
      </VCardText>
    </VCard>
    <VAlert v-else-if="galatMuat" type="error" variant="tonal">{{ galatMuat }}</VAlert>

    <template v-else-if="data">
      <!-- ═══ Ringkasan ═══ -->
      <VRow class="mb-2">
        <VCol v-for="k in [
          { judul: 'Rombel', nilai: data.ringkasan.rombel, ikon: 'tabler-school', warna: 'primary', saring: 'semua' },
          { judul: 'Terkirim', nilai: data.ringkasan.terkirim, ikon: 'tabler-circle-check', warna: 'success', saring: 'terkirim' },
          { judul: 'Ada perubahan', nilai: data.ringkasan.berubah, ikon: 'tabler-refresh-alert', warna: 'warning', saring: 'ubah' },
          { judul: 'Belum dikirim', nilai: data.ringkasan.belum, ikon: 'tabler-cloud-off', warna: 'error', saring: 'belum' },
        ]" :key="k.judul" cols="6" md="3">
          <VCard class="kartu-ringkas h-100" :class="{ aktif: saring === k.saring }" @click="saring = k.saring">
            <VCardText class="d-flex align-center gap-3">
              <VAvatar :color="k.warna" variant="tonal" rounded size="42">
                <VIcon :icon="k.ikon" size="24" />
              </VAvatar>
              <div>
                <div class="text-h4 font-weight-medium">{{ k.nilai }}</div>
                <div class="text-body-2">{{ k.judul }}</div>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <VCard>
        <VCardItem class="pb-2">
          <VCardTitle class="d-flex align-center flex-wrap gap-3">
            Daftar Kelas
            <VChip size="small" label color="primary" variant="tonal">
              {{ data.ringkasan.nilai_terkirim }} / {{ data.ringkasan.nilai_total }} nilai terkirim
            </VChip>
          </VCardTitle>
          <template #append>
            <div class="d-flex gap-2 flex-wrap">
              <VBtn variant="tonal" prepend-icon="tabler-refresh" :loading="memuat" @click="muat">Muat Ulang</VBtn>
              <VBtn color="primary" prepend-icon="tabler-send" :disabled="!jumlahPerlu || !adaPengaturan || proses.berjalan"
                @click="konfirmasiSemua = true">
                Kirim Semua yang Perlu ({{ jumlahPerlu }})
              </VBtn>
            </div>
          </template>
        </VCardItem>

        <VCardText class="pt-2">
          <VAlert variant="tonal" color="warning" density="compact" icon="tabler-alert-triangle" class="mb-4">
            Prioritaskan nilai semester tingkat akhir: rapor 5 semester untuk kelas 12 dan 7 semester untuk kelas 13.
          </VAlert>
          <VAlert v-if="!adaPengaturan" variant="tonal" color="secondary" density="compact" icon="tabler-plug-off" class="mb-4">
            Atur koneksi Dapodik terlebih dahulu sebelum mengirim nilai.
          </VAlert>
          <div class="kotak-cp d-flex flex-wrap align-center gap-3 mb-4">
            <VAvatar color="primary" variant="tonal" rounded size="38">
              <VIcon icon="tabler-file-description" />
            </VAvatar>
            <div class="flex-grow-1">
              <div class="font-weight-medium text-high-emphasis">Kirim deskripsi capaian kompetensi (CP)</div>
              <div class="text-caption text-medium-emphasis">
                Aktif di {{ data.ringkasan.kirim_deskripsi }} dari {{ data.ringkasan.rombel }} kelas. Nilai selalu dikirim;
                sakelar ini hanya mengatur deskripsinya. Atur per kelas di kolom <b>Kirim CP</b>.
              </div>
            </div>
            <VSwitch :model-value="cpSemua === true" :indeterminate="cpSemua === null" color="primary" hide-details
              inset :loading="mengaturCp" :disabled="mengaturCp || proses.berjalan || !data.rombel.length"
              :label="cpSemua === true ? 'Semua kelas' : cpSemua === false ? 'Mati semua' : 'Sebagian'"
              @update:model-value="v => (konfirmasiCp = { tampil: true, aktif: !!v })" />
          </div>
          <div class="d-flex flex-wrap gap-3 align-center">
            <VChipGroup v-model="saring" mandatory selected-class="text-primary" class="flex-grow-1">
              <VChip value="semua" label variant="outlined">Semua</VChip>
              <VChip value="perlu" label variant="outlined">Perlu dikirim ({{ jumlahPerlu }})</VChip>
              <VChip value="belum" label variant="outlined">Belum dikirim</VChip>
              <VChip value="ubah" label variant="outlined">Ada perubahan</VChip>
              <VChip value="terkirim" label variant="outlined">Terkirim</VChip>
            </VChipGroup>
            <AppSelect v-model="tingkat" :items="pilihanTingkat" placeholder="Semua tingkat" clearable
              style="inline-size: 11rem;" />
            <AppTextField v-model="cari" placeholder="Cari kelas / wali" prepend-inner-icon="tabler-search" clearable
              style="inline-size: 15rem;" />
          </div>
        </VCardText>
        <VDivider />

        <VTable class="text-no-wrap tabel-kelas">
          <thead>
            <tr>
              <th>Kelas</th>
              <th class="text-center">Mapel</th>
              <th style="min-inline-size: 180px;">Nilai Terkirim</th>
              <th>Perubahan</th>
              <th>Terakhir Dikirim</th>
              <th>Status</th>
              <th class="text-center">Kirim CP</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-if="!daftarRombel.length">
              <td colspan="8" class="text-center py-8 text-medium-emphasis">Tidak ada kelas yang cocok.</td>
            </tr>
            <tr v-for="r in daftarRombel" :key="r.rombongan_belajar_id">
              <td class="py-3">
                <div class="font-weight-medium text-high-emphasis">{{ r.nama }}</div>
                <div class="text-caption text-medium-emphasis">{{ r.wali_kelas }}</div>
              </td>
              <td class="text-center">
                <VTooltip location="top">
                  <template #activator="{ props }">
                    <span v-bind="props">{{ r.matev_terkirim }}/{{ r.mapel }}</span>
                  </template>
                  Mata evaluasi terkirim / mapel rapor (dibuat: {{ r.matev }})
                </VTooltip>
              </td>
              <td>
                <div class="d-flex align-center gap-2">
                  <VProgressLinear :model-value="persen(r.nilai_terkirim, r.nilai_total)" height="8" rounded
                    :color="r.status === 'terkirim' ? 'success' : r.nilai_terkirim ? 'warning' : 'secondary'" />
                  <span class="text-caption" style="min-inline-size: 64px;">{{ r.nilai_terkirim }}/{{ r.nilai_total }}</span>
                </div>
              </td>
              <td>
                <div v-if="r.status !== 'belum' && r.status !== 'lama' && jumlahPerubahan(r)" class="d-flex gap-1 flex-wrap">
                  <VChip v-if="r.nilai_berubah" size="x-small" color="warning" label>{{ r.nilai_berubah }} berubah</VChip>
                  <VChip v-if="r.nilai_baru" size="x-small" color="info" label>+{{ r.nilai_baru }} baru</VChip>
                  <VChip v-if="r.deskripsi_berubah" size="x-small" color="primary" label>{{ r.deskripsi_berubah }} deskripsi</VChip>
                </div>
                <span v-else class="text-medium-emphasis">-</span>
              </td>
              <td class="text-body-2">{{ r.terakhir || '-' }}</td>
              <td>
                <VChip size="small" label :color="gayaStatus[r.status].warna" :prepend-icon="gayaStatus[r.status].ikon">
                  {{ gayaStatus[r.status].teks }}
                </VChip>
              </td>
              <td>
                <div class="d-flex justify-center">
                  <VSwitch :model-value="r.kirim_deskripsi" color="primary" density="compact" hide-details inset
                    :disabled="mengaturCp || proses.berjalan" @update:model-value="v => aturCpKelas(r, !!v)" />
                  <VTooltip activator="parent" location="top">
                    {{ r.kirim_deskripsi ? 'Deskripsi (CP) ikut dikirim' : 'Hanya nilai yang dikirim, tanpa deskripsi' }}
                  </VTooltip>
                </div>
              </td>
              <td class="text-end">
                <div class="d-flex justify-end align-center gap-1">
                  <VBtn v-if="r.status === 'belum'" size="small" prepend-icon="tabler-send"
                    :disabled="!adaPengaturan || proses.berjalan" @click="kirimSatuKelas(r)">
                    Kirim
                  </VBtn>
                  <VBtn v-else-if="r.status === 'berubah'" size="small" color="warning" prepend-icon="tabler-refresh"
                    :disabled="!adaPengaturan || proses.berjalan" @click="kirimSatuKelas(r)">
                    Kirim Ulang
                  </VBtn>
                  <VBtn v-else-if="r.status === 'lama'" size="small" color="info" prepend-icon="tabler-refresh"
                    :disabled="!adaPengaturan || proses.berjalan" @click="kirimSatuKelas(r)">
                    Kirim Ulang
                  </VBtn>
                  <VBtn v-else-if="r.status === 'terkirim'" size="small" variant="tonal" color="success"
                    prepend-icon="tabler-check" :ripple="false" class="tidak-klik">
                    Terkirim
                  </VBtn>
                  <VTooltip v-else location="top">
                    <template #activator="{ props }">
                      <VBtn v-bind="props" size="small" variant="tonal" color="secondary">Kirim</VBtn>
                    </template>
                    {{ r.status === 'tanpa_mapel' ? 'Kelas ini belum punya pembelajaran ber-kelompok & no urut.' : 'Belum ada nilai akhir di kelas ini.' }}
                  </VTooltip>
                  <VBtn icon variant="text" size="small" color="secondary" @click="lihatRincian(r)">
                    <VIcon icon="tabler-list-details" />
                    <VTooltip activator="parent" location="top">Rincian per mapel</VTooltip>
                  </VBtn>
                  <VMenu>
                    <template #activator="{ props }">
                      <VBtn v-bind="props" icon variant="text" size="small" color="secondary">
                        <VIcon icon="tabler-dots-vertical" />
                      </VBtn>
                    </template>
                    <VList density="compact">
                      <VListItem prepend-icon="tabler-list-details" title="Rincian per mapel" @click="lihatRincian(r)" />
                      <VListItem prepend-icon="tabler-send" title="Kirim ulang SEMUA nilai"
                        :disabled="!adaPengaturan || proses.berjalan || !r.nilai_total" @click="kirimSatuKelas(r, true)" />
                    </VList>
                  </VMenu>
                </div>
              </td>
            </tr>
          </tbody>
        </VTable>
        <VCardText class="text-caption text-medium-emphasis">
          <b>Kirim Ulang</b> hanya mengirim nilai yang baru atau berubah sejak terakhir dikirim. Deskripsi capaian
          kompetensi (CP) ikut dikirim bila sakelar <b>Kirim CP</b> kelas itu aktif (diringkas maksimal 300 karakter
          sesuai batas Dapodik); deskripsi yang berubah juga membuat kelas perlu dikirim ulang. Bila CP diaktifkan lagi
          untuk kelas yang sudah terkirim tanpa deskripsi, kelas itu menjadi <i>Ada perubahan</i> → Kirim Ulang. Kelas berstatus
          <i>Terkirim (cara lama)</i> dikirim dari halaman lama sehingga rinciannya belum tercatat — kirim ulang sekali
          agar perubahan berikutnya terpantau.
          <RouterLink :to="{ name: 'sinkronisasi-kirim-nilai-dapodik-lama' }">Buka halaman lama</RouterLink>.
        </VCardText>
      </VCard>
    </template>

    <!-- ═══ Dialog rincian kelas ═══ -->
    <VDialog v-model="rincian.tampil" max-width="1100" scrollable>
      <VCard>
        <VCardItem>
          <VCardTitle class="d-flex align-center flex-wrap gap-3">
            Rincian Kelas {{ rincian.rombel?.nama }}
            <VChip v-if="rincian.rombel" size="small" label :color="gayaStatus[rincian.rombel.status].warna">
              {{ gayaStatus[rincian.rombel.status].teks }}
            </VChip>
          </VCardTitle>
          <VCardSubtitle>Klik baris yang berubah untuk melihat nama siswa dan nilainya.</VCardSubtitle>
          <div v-if="rincian.rombel" class="d-flex align-center gap-2 mt-2">
            <VSwitch :model-value="rincian.rombel.kirim_deskripsi" color="primary" density="compact" hide-details inset
              :disabled="mengaturCp || proses.berjalan" label="Kirim deskripsi (CP) untuk kelas ini"
              @update:model-value="v => aturCpKelas(rincian.rombel, !!v)" />
          </div>
          <template #append>
            <VBtn icon variant="text" @click="rincian.tampil = false"><VIcon icon="tabler-x" /></VBtn>
          </template>
        </VCardItem>
        <VDivider />
        <VCardText class="pa-0">
          <div v-if="rincian.memuat && !rincian.data" class="text-center py-10">
            <VProgressCircular indeterminate color="primary" />
          </div>
          <VTable v-else-if="rincian.data" density="comfortable" class="text-no-wrap">
            <thead>
              <tr>
                <th>Mata Pelajaran</th>
                <th>Mata Evaluasi</th>
                <th style="min-inline-size: 150px;">Nilai Terkirim</th>
                <th>Perubahan</th>
                <th>Terakhir</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <template v-for="m in rincian.data.mapel" :key="m.pembelajaran_id">
                <tr :class="{ 'cursor-pointer': adaRinci(m) }"
                  @click="adaRinci(m) && (rincian.buka[m.pembelajaran_id] = !rincian.buka[m.pembelajaran_id])">
                  <td class="py-2">
                    <div class="d-flex align-center gap-1">
                      <VIcon v-if="adaRinci(m)" size="18"
                        :icon="rincian.buka[m.pembelajaran_id] ? 'tabler-chevron-down' : 'tabler-chevron-right'" />
                      <div>
                        <div class="font-weight-medium text-high-emphasis text-wrap">{{ m.nama }}</div>
                        <div class="text-caption text-medium-emphasis">{{ m.guru }}</div>
                      </div>
                    </div>
                  </td>
                  <td>
                    <VChip size="x-small" label :color="!m.id_evaluasi ? 'secondary' : m.matev_status ? 'success' : 'warning'">
                      {{ !m.id_evaluasi ? 'belum dibuat' : m.matev_status ? 'terkirim' : 'belum dikirim' }}
                    </VChip>
                  </td>
                  <td>
                    <div class="d-flex align-center gap-2">
                      <VProgressLinear :model-value="persen(m.nilai_terkirim, m.nilai_total)" height="6" rounded
                        :color="statusMapel(m).warna" />
                      <span class="text-caption">{{ m.nilai_terkirim }}/{{ m.nilai_total }}</span>
                    </div>
                  </td>
                  <td>
                    <div class="d-flex gap-1 flex-wrap">
                      <VChip v-if="m.nilai_berubah" size="x-small" color="warning" label>{{ m.nilai_berubah }} berubah</VChip>
                      <VChip v-if="m.nilai_baru && (m.nilai_terkirim || m.nilai_berubah)" size="x-small" color="info" label>
                        +{{ m.nilai_baru }} baru
                      </VChip>
                      <VChip v-if="m.deskripsi_berubah" size="x-small" color="primary" label>{{ m.deskripsi_berubah }} deskripsi</VChip>
                      <span v-if="!m.nilai_berubah && !m.deskripsi_berubah && !(m.nilai_baru && (m.nilai_terkirim || m.nilai_berubah))"
                        class="text-medium-emphasis">-</span>
                    </div>
                  </td>
                  <td class="text-body-2">{{ m.terakhir || '-' }}</td>
                  <td><VChip size="small" label :color="statusMapel(m).warna">{{ statusMapel(m).teks }}</VChip></td>
                  <td class="text-end">
                    <VBtn size="small" variant="tonal" :disabled="!adaPengaturan || proses.berjalan || !m.nilai_total"
                      @click.stop="kirimSatuMapel(rincian.rombel, m)">
                      {{ m.nilai_terkirim || m.nilai_berubah ? 'Kirim Ulang' : 'Kirim' }}
                    </VBtn>
                  </td>
                </tr>
                <tr v-if="rincian.buka[m.pembelajaran_id]" class="baris-rinci">
                  <td colspan="7" class="py-3">
                    <div v-if="m.berubah.length" class="mb-2">
                      <div class="text-caption text-medium-emphasis mb-1">Nilai berubah sejak terakhir dikirim:</div>
                      <div class="d-flex flex-wrap gap-2">
                        <VChip v-for="(s, i) in m.berubah" :key="i" size="small" variant="tonal" color="warning">
                          {{ s.nama }}: <s class="mx-1">{{ s.lama }}</s> → <b class="ms-1">{{ s.baru }}</b>
                        </VChip>
                      </div>
                    </div>
                    <div v-if="m.baru.length" class="mb-2">
                      <div class="text-caption text-medium-emphasis mb-1">Nilai baru (belum pernah dikirim):</div>
                      <div class="d-flex flex-wrap gap-2">
                        <VChip v-for="(s, i) in m.baru" :key="i" size="small" variant="tonal" color="info">
                          {{ s.nama }}: <b class="ms-1">{{ s.baru }}</b>
                        </VChip>
                      </div>
                    </div>
                    <div v-if="m.deskripsi?.length">
                      <div class="text-caption text-medium-emphasis mb-1">
                        Deskripsi baru / berubah (nilai sama) — yang akan dikirim ke Dapodik:
                      </div>
                      <div v-for="(s, i) in m.deskripsi" :key="i" class="deskripsi-siswa">
                        <b>{{ s.nama }}</b>
                        <span class="text-medium-emphasis">{{ s.deskripsi || '(deskripsi dihapus — dikirim tanpa deskripsi)' }}</span>
                      </div>
                    </div>
                  </td>
                </tr>
              </template>
              <tr v-if="!rincian.data.mapel.length">
                <td colspan="7" class="text-center py-8 text-medium-emphasis">Kelas ini belum punya mapel rapor.</td>
              </tr>
            </tbody>
          </VTable>
        </VCardText>
        <VDivider />
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="rincian.tampil = false">Tutup</VBtn>
          <VBtn v-if="rincian.rombel && perluKirim(rincian.rombel)" color="primary" prepend-icon="tabler-send"
            :disabled="!adaPengaturan || proses.berjalan" @click="kirimSatuKelas(rincian.rombel)">
            {{ rincian.rombel.status === 'belum' ? 'Kirim Kelas Ini' : 'Kirim Ulang Perubahan' }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ═══ Dialog progres pengiriman ═══ -->
    <VDialog v-model="proses.tampil" max-width="640" persistent scrollable>
      <VCard>
        <VCardItem>
          <VCardTitle class="text-wrap">{{ proses.judul }}</VCardTitle>
          <VCardSubtitle v-if="proses.berjalan">Jangan tutup halaman ini sampai selesai.</VCardSubtitle>
          <VCardSubtitle v-else>
            Selesai · {{ ringkasProses.dikirim }} nilai terkirim{{ ringkasProses.gagal ? ` · ${ringkasProses.gagal} mapel gagal` : '' }}
          </VCardSubtitle>
        </VCardItem>
        <VCardText class="pt-0">
          <VProgressLinear :model-value="totalLangkah ? persen(langkahSelesai, totalLangkah) : 0"
            :indeterminate="proses.berjalan && !totalLangkah" height="10" rounded
            :color="ringkasProses.gagal ? 'warning' : 'primary'" class="mb-4" />
          <div v-for="(k, ki) in proses.kelas" :key="ki" class="mb-4">
            <div class="d-flex align-center justify-space-between mb-1">
              <span class="font-weight-medium text-high-emphasis">{{ k.nama }}</span>
              <span class="text-caption text-medium-emphasis">{{ k.tahap }}</span>
            </div>
            <div v-for="(m, mi) in k.mapel" :key="mi" class="d-flex align-start gap-2 py-1 langkah">
              <VProgressCircular v-if="m.status === 'proses'" indeterminate size="18" width="2" color="primary" class="mt-1" />
              <VIcon v-else size="20" :icon="ikonLangkah[m.status].ikon" :color="ikonLangkah[m.status].warna" class="mt-1" />
              <div class="flex-grow-1">
                <div class="text-body-2 text-high-emphasis">{{ m.nama }}</div>
                <div v-if="m.pesan" class="text-caption" :class="m.status === 'gagal' ? 'text-error' : 'text-medium-emphasis'">
                  {{ m.pesan }}
                </div>
              </div>
            </div>
          </div>
          <VAlert v-if="proses.galat" type="error" variant="tonal" :title="proses.berjalan ? 'Terjadi galat' : 'Pengiriman bermasalah'">
            <div>{{ proses.galat.pesan }}</div>
            <ul v-if="proses.galat.saran?.length" class="mt-2 ps-4">
              <li v-for="(s, i) in proses.galat.saran" :key="i" class="mb-1">{{ s }}</li>
            </ul>
            <details v-if="proses.galat.teknis && proses.galat.teknis !== proses.galat.pesan" class="mt-2 text-body-2">
              <summary class="cursor-pointer">Pesan asli Dapodik</summary>
              <div class="mt-1 rincian-teknis">{{ proses.galat.teknis }}</div>
            </details>
          </VAlert>
        </VCardText>
        <VDivider />
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn v-if="proses.berjalan" color="error" variant="tonal" :disabled="proses.berhenti"
            @click="proses.berhenti = true">
            {{ proses.berhenti ? 'Menghentikan…' : 'Hentikan' }}
          </VBtn>
          <VBtn v-else color="primary" @click="proses.tampil = false">Tutup</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ═══ Konfirmasi sakelar CP semua kelas ═══ -->
    <VDialog v-model="konfirmasiCp.tampil" max-width="480">
      <VCard :title="konfirmasiCp.aktif ? 'Aktifkan kirim CP untuk semua kelas?' : 'Matikan kirim CP untuk semua kelas?'">
        <VCardText>
          <template v-if="konfirmasiCp.aktif">
            Deskripsi capaian kompetensi akan ikut dikirim untuk {{ data?.ringkasan.rombel }} kelas. Kelas yang sudah
            terkirim tanpa deskripsi akan berstatus <b>Ada perubahan</b> sehingga bisa dikirim ulang.
          </template>
          <template v-else>
            Untuk {{ data?.ringkasan.rombel }} kelas hanya nilai yang dikirim, tanpa deskripsi. Deskripsi yang sudah
            terkirim sebelumnya tidak dihapus oleh e-Rapor.
          </template>
          Pengaturan per kelas yang sudah ada akan diganti.
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="konfirmasiCp.tampil = false">Batal</VBtn>
          <VBtn :color="konfirmasiCp.aktif ? 'primary' : 'warning'" @click="aturCpSemua">
            {{ konfirmasiCp.aktif ? 'Aktifkan' : 'Matikan' }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ═══ Konfirmasi kirim semua ═══ -->
    <VDialog v-model="konfirmasiSemua" max-width="480">
      <VCard title="Kirim semua kelas yang perlu?">
        <VCardText>
          {{ jumlahPerlu }} kelas berstatus belum dikirim / ada perubahan akan dikirim satu per satu. Kelas yang
          sudah pernah dikirim hanya mengirim nilai/deskripsi yang baru atau berubah.
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="konfirmasiSemua = false">Batal</VBtn>
          <VBtn color="primary" @click="kirimSemuaKelas">Kirim</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar.tampil" :color="snackbar.warna" location="top end">{{ snackbar.teks }}</VSnackbar>
  </section>
</template>

<style scoped>
.kartu-ringkas {
  cursor: pointer;
  transition: box-shadow 0.2s, transform 0.2s;
}

.kartu-ringkas:hover {
  transform: translateY(-2px);
}

.kartu-ringkas.aktif {
  outline: 2px solid rgb(var(--v-theme-primary));
}

.rincian-teknis {
  word-break: break-all;
  white-space: normal;
}

.baris-rinci {
  background: rgba(var(--v-theme-on-surface), 0.03);
}

.kotak-cp {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
  padding: 10px 14px;
}

.deskripsi-siswa {
  display: flex;
  gap: 0.5rem;
  font-size: 0.8125rem;
  padding-block: 4px;
  white-space: normal;
}

.deskripsi-siswa b {
  flex: 0 0 180px;
}

.deskripsi-siswa + .deskripsi-siswa {
  border-block-start: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
}

.langkah + .langkah {
  border-block-start: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
}

.tidak-klik {
  pointer-events: none;
}

.ikon-putar :deep(.v-icon) {
  animation: putar 1s linear infinite;
}

@keyframes putar {
  to {
    transform: rotate(360deg);
  }
}
</style>
