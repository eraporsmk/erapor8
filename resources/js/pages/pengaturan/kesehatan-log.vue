<script setup>
import { setelTandaKesehatan } from '@/utils/tandaKesehatan'

definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Kesehatan & Log',
  },
})

const route = useRoute()
const router = useRouter()
const TAB = ['kesehatan', 'ganda', 'log']
const tab = ref(TAB.includes(route.query.tab) ? route.query.tab : 'kesehatan')

// ---------------------------------------------------------------- Pemberitahuan singkat
const snackbar = ref({ tampil: false, warna: 'success', teks: '' })
const beritahu = (warna, teks) => {
  snackbar.value = { tampil: true, warna, teks }
}
const pesanGalat = (error, cadangan) => error?.response?._data?.message || cadangan

const ukuran = byte => {
  const satuan = ['B', 'KB', 'MB', 'GB']
  let i = 0
  while (byte >= 1024 && i < satuan.length - 1) {
    byte /= 1024
    i++
  }
  return `${i ? byte.toFixed(1).replace('.', ',') : byte} ${satuan[i]}`
}
const salin = async (teks, pesan = 'Disalin.') => {
  try {
    await navigator.clipboard.writeText(teks)
    beritahu('success', pesan)
  } catch {
    beritahu('error', 'Tidak bisa menyalin otomatis. Blok teksnya lalu tekan Ctrl+C.')
  }
}

// ---------------------------------------------------------------- Cek Kesehatan
const gaya = {
  masalah: { warna: 'error', ikon: 'tabler-circle-x', teks: 'Masalah' },
  peringatan: { warna: 'warning', ikon: 'tabler-alert-triangle', teks: 'Perhatian' },
  baik: { warna: 'success', ikon: 'tabler-circle-check', teks: 'Baik' },
}
const urutan = { masalah: 0, peringatan: 1, baik: 2 }
const memuatCek = ref(false)
const hasilCek = ref([])
const ringkas = ref(null)
const waktuCek = ref(null)
const cekUrut = computed(() => [...hasilCek.value].sort((a, b) => urutan[a.status] - urutan[b.status]))

const muatKesehatan = async () => {
  memuatCek.value = true
  try {
    const res = await $api('/sistem/kesehatan', { query: { semester_id: $semester.semester_id } })
    hasilCek.value = res.cek
    ringkas.value = res.ringkas
    setelTandaKesehatan(res.ringkas)
    waktuCek.value = res.waktu
  } catch (error) {
    beritahu('error', pesanGalat(error, 'Cek kesehatan gagal dimuat.'))
  } finally {
    memuatCek.value = false
  }
}
const bukaTautan = tautan => {
  if (tautan === 'log' || tautan === 'ganda')
    tab.value = tautan
  else if (tautan)
    router.push({ name: tautan })
}
const salinHasilCek = () => {
  const baris = cekUrut.value.map(c => {
    let s = `[${gaya[c.status].teks}] ${c.judul}: ${c.nilai}`
    if (c.status !== 'baik')
      s += `\n    ${c.keterangan}${c.saran ? `\n    Saran: ${c.saran}` : ''}`
    return s
  })
  salin(`Cek Kesehatan e-Rapor (${waktuCek.value})\n${baris.join('\n')}`, 'Hasil cek disalin. Tempelkan saat meminta bantuan.')
}

// ---------------------------------------------------------------- Log
const daftarLog = ref([])
const berkas = ref(null)
const level = ref('semua')
const cari = ref('')
const entri = ref([])
const posisiSebelum = ref(null)
const masihAda = ref(false)
const batasPindai = ref(false)
const memuatLog = ref(false)
const memuatLebih = ref(false)
const terbuka = ref([])
const pilihanLevel = [
  { title: 'Semua', value: 'semua' },
  { title: 'Peringatan & Error', value: 'warning' },
  { title: 'Hanya Error', value: 'error' },
]
const warnaLevel = lv => ({
  emergency: 'error', alert: 'error', critical: 'error', error: 'error',
  warning: 'warning', notice: 'info', info: 'info', debug: 'secondary',
}[lv] || 'secondary')
const berkasAktif = computed(() => daftarLog.value.find(b => b.nama === berkas.value))

const muatDaftarLog = async () => {
  try {
    const res = await $api('/sistem/log', { query: { semester_id: $semester.semester_id } })
    daftarLog.value = res.berkas
    if (!berkas.value || !daftarLog.value.some(b => b.nama === berkas.value))
      berkas.value = daftarLog.value.find(b => b.nama === 'laravel.log')?.nama || daftarLog.value[0]?.nama || null
  } catch (error) {
    beritahu('error', pesanGalat(error, 'Daftar log gagal dimuat.'))
  }
}
const bacaLog = async (lanjut = false) => {
  if (!berkas.value)
    return
  const memuat = lanjut ? memuatLebih : memuatLog
  memuat.value = true
  try {
    const res = await $api('/sistem/log/baca', {
      query: {
        berkas: berkas.value,
        jumlah: 100,
        level: level.value === 'semua' ? undefined : level.value,
        cari: cari.value || undefined,
        sebelum: lanjut ? posisiSebelum.value : undefined,
        semester_id: $semester.semester_id,
      },
    })
    if (!lanjut) {
      entri.value = []
      terbuka.value = []
    }
    entri.value.push(...res.entri)
    posisiSebelum.value = res.sebelum
    masihAda.value = res.masih_ada
    batasPindai.value = res.batas_pindai
  } catch (error) {
    beritahu('error', pesanGalat(error, 'Log gagal dibaca.'))
  } finally {
    memuat.value = false
  }
}
watch([berkas, level], () => bacaLog())
const terapkanCari = () => bacaLog()

const mengunduh = ref(false)
const unduhLog = async () => {
  mengunduh.value = true
  try {
    const res = await $api.raw('/sistem/log/unduh', {
      query: { berkas: berkas.value, semester_id: $semester.semester_id },
      responseType: 'blob',
    })
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(res._data)
    tautan.download = berkas.value
    tautan.click()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 10000)
  } catch (error) {
    beritahu('error', `Berkas ${berkas.value} gagal diunduh.`)
  } finally {
    mengunduh.value = false
  }
}

const dialogKosongkan = ref(false)
const mengosongkan = ref(false)
const kosongkanLog = async () => {
  mengosongkan.value = true
  try {
    const res = await $api('/sistem/log/kosongkan', {
      method: 'POST',
      body: { berkas: berkas.value, semester_id: $semester.semester_id },
    })
    beritahu('success', res.message)
    dialogKosongkan.value = false
    await muatDaftarLog()
    await bacaLog()
  } catch (error) {
    beritahu('error', pesanGalat(error, 'Log gagal dikosongkan.'))
  } finally {
    mengosongkan.value = false
  }
}
const teksEntri = e => [`[${e.waktu || '-'}] ${(e.level || '').toUpperCase()}: ${e.pesan}`, e.detail].filter(Boolean).join('\n')

let logDimuat = false
const bukaTabLog = async () => {
  if (logDimuat)
    return
  logDimuat = true
  await muatDaftarLog() // memilih berkas → watch di atas langsung membaca log
}
// ---------------------------------------------------------------- Data Ganda (sama dengan php artisan sinkron:cek-ganda)
const memuatGanda = ref(false)
const ganda = ref(null)
const jumlahGanda = computed(() => (ganda.value?.kelompok ?? []).reduce((n, k) => n + k.baris.length, 0))
const muatGanda = async () => {
  memuatGanda.value = true
  try {
    ganda.value = await $api('/sistem/data-ganda', { query: { semester_id: $semester.semester_id } })
  } catch (error) {
    beritahu('error', pesanGalat(error, 'Data ganda gagal diperiksa.'))
  } finally {
    memuatGanda.value = false
  }
}
const salinGanda = () => {
  const teks = ganda.value.kelompok.filter(k => k.baris.length).map(k =>
    [`${k.judul}: ${k.baris.length}`, k.kolom.join(' | '), ...k.baris.map(b => b.join(' | '))].join('\n'),
  ).join('\n\n')
  salin(`Data ganda semester ${ganda.value.semester}\n\n${teks || 'Tidak ada data dobel.'}`, 'Hasil cek data ganda disalin.')
}

const bukaTab = t => {
  if (t === 'log')
    bukaTabLog()
  if (t === 'ganda' && !ganda.value && !memuatGanda.value)
    muatGanda()
}
watch(tab, t => {
  router.replace({ query: { ...route.query, tab: t === 'kesehatan' ? undefined : t } })
  bukaTab(t)
})
onMounted(() => {
  muatKesehatan()
  bukaTab(tab.value)
})
</script>

<template>
  <section>
    <VTabs v-model="tab" class="mb-4">
      <VTab value="kesehatan" prepend-icon="tabler-heartbeat">Cek Kesehatan</VTab>
      <VTab value="ganda" prepend-icon="tabler-copy">Data Ganda</VTab>
      <VTab value="log" prepend-icon="tabler-file-text">Log</VTab>
    </VTabs>

    <VWindow v-model="tab" class="disable-tab-transition">
      <!-- ============================================================ Cek Kesehatan -->
      <VWindowItem value="kesehatan">
        <VCard>
          <VCardItem class="pb-4">
            <VCardTitle>Cek Kesehatan e-Rapor</VCardTitle>
            <VCardSubtitle class="text-wrap">
              Keadaan instalasi dalam satu layar. Tidak ada yang diubah; halaman ini hanya memeriksa.
              <span v-if="waktuCek"> Diperiksa {{ waktuCek }}.</span>
            </VCardSubtitle>
            <template #append>
              <div class="d-flex gap-2 flex-wrap">
                <VBtn variant="tonal" prepend-icon="tabler-copy" :disabled="!hasilCek.length" @click="salinHasilCek">
                  Salin Hasil
                </VBtn>
                <VBtn prepend-icon="tabler-refresh" :loading="memuatCek" @click="muatKesehatan">Periksa Ulang</VBtn>
              </div>
            </template>
          </VCardItem>
          <VCardText v-if="ringkas" class="d-flex gap-2 flex-wrap pt-0">
            <VChip v-for="s in ['masalah', 'peringatan', 'baik']" :key="s" :color="gaya[s].warna" :prepend-icon="gaya[s].ikon"
              label>
              {{ ringkas[s] }} {{ gaya[s].teks }}
            </VChip>
          </VCardText>
          <VDivider />
          <VCardText v-if="memuatCek && !hasilCek.length" class="text-center py-10">
            <VProgressCircular :size="60" indeterminate color="primary" />
          </VCardText>
          <VList v-else lines="three" class="py-0">
            <template v-for="(c, i) in cekUrut" :key="c.kunci">
              <VDivider v-if="i" />
              <VListItem class="py-3">
                <template #prepend>
                  <VAvatar :color="gaya[c.status].warna" variant="tonal" rounded size="40" class="me-1">
                    <VIcon :icon="gaya[c.status].ikon" />
                  </VAvatar>
                </template>
                <VListItemTitle class="d-flex align-center flex-wrap gap-2 mb-1">
                  <span class="font-weight-medium">{{ c.judul }}</span>
                  <VChip size="x-small" :color="gaya[c.status].warna" label>{{ gaya[c.status].teks }}</VChip>
                </VListItemTitle>
                <div class="text-body-1 text-high-emphasis text-wrap">{{ c.nilai }}</div>
                <div class="text-body-2 text-wrap">{{ c.keterangan }}</div>
                <div v-if="c.saran" class="text-body-2 text-wrap mt-1">
                  <VIcon icon="tabler-bulb" size="16" color="warning" class="me-1" />{{ c.saran }}
                </div>
                <template v-if="c.tautan" #append>
                  <VBtn size="small" variant="tonal" @click="bukaTautan(c.tautan)">
                    {{ { log: 'Buka Log', ganda: 'Lihat Rincian' }[c.tautan] || 'Buka' }}
                  </VBtn>
                </template>
              </VListItem>
            </template>
          </VList>
        </VCard>
      </VWindowItem>

      <!-- ============================================================ Data Ganda -->
      <VWindowItem value="ganda">
        <VCard>
          <VCardItem class="pb-4">
            <VCardTitle>Data Ganda</VCardTitle>
            <VCardSubtitle class="text-wrap">
              Data dobel hasil sinkron Dapodik<span v-if="ganda"> semester {{ ganda.semester }}</span>. Hanya memeriksa,
              tidak ada yang diubah. Rapikan di Dapodik / e-Rapor, lalu sinkron ulang.
            </VCardSubtitle>
            <template #append>
              <div class="d-flex gap-2 flex-wrap">
                <VBtn variant="tonal" prepend-icon="tabler-copy" :disabled="!ganda" @click="salinGanda">Salin Hasil</VBtn>
                <VBtn prepend-icon="tabler-refresh" :loading="memuatGanda" @click="muatGanda">Periksa Ulang</VBtn>
              </div>
            </template>
          </VCardItem>
          <VDivider />
          <VCardText v-if="memuatGanda && !ganda" class="text-center py-10">
            <VProgressCircular :size="60" indeterminate color="primary" />
          </VCardText>
          <template v-else-if="ganda">
            <VCardText v-if="!jumlahGanda">
              <VAlert type="success" variant="tonal">
                Tidak ada rombel, siswa, mapel, atau ekstrakurikuler yang dobel di semester ini.
              </VAlert>
            </VCardText>
            <VExpansionPanels v-else variant="accordion" multiple class="pa-4">
              <VExpansionPanel v-for="k in ganda.kelompok" :key="k.kunci" :disabled="!k.baris.length">
                <VExpansionPanelTitle>
                  <div class="d-flex align-center gap-3 flex-wrap">
                    <VChip size="small" :color="k.baris.length ? 'warning' : 'success'" label>
                      {{ k.baris.length ? `${k.baris.length} temuan` : 'Tidak ada' }}
                    </VChip>
                    <div>
                      <div class="font-weight-medium">{{ k.judul }}</div>
                      <div class="text-body-2 text-medium-emphasis">{{ k.keterangan }}</div>
                    </div>
                  </div>
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                  <VTable density="compact" class="border rounded">
                    <thead>
                      <tr>
                        <th v-for="kolom in k.kolom" :key="kolom">{{ kolom }}</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="(b, i) in k.baris" :key="i">
                        <td v-for="(isi, j) in b" :key="j">{{ isi }}</td>
                      </tr>
                    </tbody>
                  </VTable>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
          </template>
        </VCard>
      </VWindowItem>

      <!-- ============================================================ Log -->
      <VWindowItem value="log">
        <VCard>
          <VCardItem class="pb-2">
            <VCardTitle>Log e-Rapor</VCardTitle>
            <VCardSubtitle class="text-wrap">
              Catatan kejadian dan galat dari folder <code>storage/logs</code>. Yang tampil hanya bagian terbaru, jadi
              berkas ratusan MB pun tetap cepat dibuka. Unduh berkasnya bila perlu dikirim ke teknisi.
            </VCardSubtitle>
          </VCardItem>
          <VCardText>
            <VRow>
              <VCol cols="12" md="4">
                <AppSelect v-model="berkas" :items="daftarLog" item-value="nama" label="Berkas log"
                  :item-title="b => `${b.nama} (${ukuran(b.ukuran)})`" no-data-text="Belum ada berkas log" />
              </VCol>
              <VCol cols="12" md="3">
                <AppSelect v-model="level" :items="pilihanLevel" label="Tampilkan" />
              </VCol>
              <VCol cols="12" md="5">
                <AppTextField v-model="cari" label="Cari (tekan Enter)" placeholder="mis. SQLSTATE, NISN, nama siswa"
                  clearable prepend-inner-icon="tabler-search" @keyup.enter="terapkanCari"
                  @click:clear="cari = ''; terapkanCari()" />
              </VCol>
            </VRow>
            <div v-if="berkasAktif" class="d-flex align-center flex-wrap gap-2 mt-4">
              <span class="text-body-2">
                {{ berkasAktif.nama }} — {{ ukuran(berkasAktif.ukuran) }}, diubah {{ berkasAktif.waktu }}
              </span>
              <VSpacer />
              <VBtn size="small" variant="tonal" prepend-icon="tabler-refresh" :loading="memuatLog"
                @click="muatDaftarLog().then(() => bacaLog())">
                Muat Ulang
              </VBtn>
              <VBtn size="small" color="success" prepend-icon="tabler-download" :loading="mengunduh" @click="unduhLog">
                Unduh
              </VBtn>
              <VTooltip :disabled="!berkasAktif.dikunci" location="top">
                <template #activator="{ props: p }">
                  <span v-bind="p">
                    <VBtn size="small" color="error" prepend-icon="tabler-eraser"
                      :disabled="berkasAktif.dikunci || !berkasAktif.ukuran" @click="dialogKosongkan = true">
                      Kosongkan
                    </VBtn>
                  </span>
                </template>
                Riwayat update/restore dipakai daftar backup, jadi tidak dikosongkan dari sini.
              </VTooltip>
            </div>
          </VCardText>
          <VDivider />

          <VCardText v-if="memuatLog" class="text-center py-10">
            <VProgressCircular :size="60" indeterminate color="primary" />
          </VCardText>
          <VCardText v-else-if="!daftarLog.length" class="text-center py-8">Belum ada berkas log.</VCardText>
          <template v-else>
            <VCardText v-if="!entri.length" class="text-center py-8">
              <template v-if="batasPindai">
                Belum ditemukan di bagian terbaru berkas. Klik <strong>Cari lebih jauh</strong> untuk menelusuri bagian
                yang lebih lama.
              </template>
              <template v-else>Tidak ada catatan yang cocok.</template>
            </VCardText>
            <VExpansionPanels v-else v-model="terbuka" multiple variant="accordion" class="log-daftar">
              <VExpansionPanel v-for="e in entri" :key="e.posisi" :value="e.posisi">
                <VExpansionPanelTitle>
                  <div class="d-flex align-start gap-3 w-100 overflow-hidden">
                    <VChip size="x-small" :color="warnaLevel(e.level)" label class="flex-shrink-0 mt-1 text-uppercase">
                      {{ e.level || 'log' }}
                    </VChip>
                    <span class="text-body-2 text-disabled flex-shrink-0 mt-1 d-none d-sm-inline">{{ e.waktu }}</span>
                    <span class="text-body-2 log-pesan">{{ e.pesan }}</span>
                  </div>
                </VExpansionPanelTitle>
                <VExpansionPanelText>
                  <div class="text-body-2 text-disabled d-sm-none mb-2">{{ e.waktu }}</div>
                  <pre class="log-detail">{{ e.pesan }}<template v-if="e.detail">{{ '\n' + e.detail }}</template></pre>
                  <div class="d-flex align-center flex-wrap gap-2 mt-2">
                    <VBtn size="small" variant="tonal" prepend-icon="tabler-copy" @click="salin(teksEntri(e))">Salin</VBtn>
                    <span v-if="e.terpotong" class="text-body-2 text-warning">
                      Catatan ini panjang dan dipotong ({{ e.jumlah_baris }} baris). Unduh berkasnya untuk isi lengkap.
                    </span>
                  </div>
                </VExpansionPanelText>
              </VExpansionPanel>
            </VExpansionPanels>
            <VCardText v-if="masihAda" class="text-center">
              <VBtn variant="tonal" prepend-icon="tabler-chevrons-down" :loading="memuatLebih" @click="bacaLog(true)">
                {{ entri.length ? 'Muat lebih lama' : 'Cari lebih jauh' }}
              </VBtn>
            </VCardText>
            <VCardText v-else-if="entri.length" class="text-center text-body-2 text-disabled">Sudah sampai awal berkas.</VCardText>
          </template>
        </VCard>
      </VWindowItem>
    </VWindow>

    <VDialog v-model="dialogKosongkan" max-width="480" :persistent="mengosongkan">
      <VCard>
        <VCardItem>
          <VCardTitle>Kosongkan {{ berkas }}?</VCardTitle>
        </VCardItem>
        <VCardText>
          Isi berkas ({{ berkasAktif ? ukuran(berkasAktif.ukuran) : '' }}) akan dihapus dan tidak bisa dikembalikan.
          Bila mungkin perlu untuk teknisi, <strong>unduh dulu</strong>. Data e-Rapor tidak terpengaruh.
        </VCardText>
        <VCardActions class="pa-4">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" :disabled="mengosongkan" @click="dialogKosongkan = false">Batal</VBtn>
          <VBtn color="error" variant="elevated" :loading="mengosongkan" @click="kosongkanLog">Kosongkan</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackbar.tampil" :color="snackbar.warna" location="top end" :timeout="4000">
      {{ snackbar.teks }}
    </VSnackbar>
  </section>
</template>

<style scoped>
.log-pesan {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  word-break: break-word;
}

.log-detail {
  overflow: auto;
  border-radius: 6px;
  background: rgba(var(--v-theme-on-surface), 0.05);
  font-size: 0.8125rem;
  max-block-size: 420px;
  padding-block: 12px;
  padding-inline: 12px;
  white-space: pre-wrap;
  word-break: break-word;
}
</style>
