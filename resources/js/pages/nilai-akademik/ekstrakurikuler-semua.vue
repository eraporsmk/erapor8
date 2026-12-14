<script setup>
/**
 * Penilaian → Nilai Ekskul (Semua Siswa).
 * Pembina memilih ekskul → SEMUA anggotanya tampil dalam satu tabel (tanpa memilih kelas) → isi predikat & deskripsi.
 * "Isi Massal" seperti Wali Kelas → Kokurikuler: centang siswa → pilih predikat / tulis deskripsi → Terapkan.
 * Deskripsi otomatis dari predikat memakai kalimat yang bisa diatur (tersimpan di browser ini).
 * Halaman lama (Nilai Ekstrakurikuler per kelas) tetap ada; keduanya memakai data yang sama.
 * Backend: NilaiEkskulController.
 */
definePage({
  meta: {
    action: 'read',
    subject: 'Ekskul',
    title: 'Nilai Ekskul (Semua Siswa)',
  },
})

const PENANDA = { nama: '{nama}', ekskul: '{ekskul}' }
const KUNCI_KALIMAT = 'erapor-kalimat-ekskul'
const KALIMAT_BAWAAN = {
  1: 'Sangat aktif dalam kegiatan {ekskul}',
  2: 'Aktif dalam kegiatan {ekskul}',
  3: 'Cukup aktif dalam kegiatan {ekskul}',
  4: 'Kurang aktif dalam kegiatan {ekskul}',
}
const dasar = { semester_id: $semester.semester_id }

const loading = ref({ ekskul: true, siswa: false, simpan: false })
const daftarEkskul = ref([])
const predikat = ref([])
const pesanGalat = ref('')
const ekskulId = ref(null)
const ekskul = ref(null)
const siswa = ref([])
const nilai = ref({}) // anggota_rombel_id → 1..4 | null (di layar)
const deskripsi = ref({}) // anggota_rombel_id → teks (di layar)
const asli = ref({}) // anggota_rombel_id → { nilai, deskripsi } tersimpan
const terpilih = ref([])
const cari = ref('')
const saringKelas = ref(null)
const saringStatus = ref(null)
const massal = ref({ nilai: null, deskripsi: '' })
const refTeksMassal = ref()
const kalimat = ref({ ...KALIMAT_BAWAAN, ...JSON.parse(localStorage.getItem(KUNCI_KALIMAT) || '{}') })
const aturKalimat = ref(false)
const dialogTimpa = ref({ tampil: false, terisi: 0 })
const notifTampil = ref(false)
const notif = ref({ color: '', title: '', text: '' })

const id = item => item.anggota_rombel_id
const bersih = teks => (teks ?? '').trim()
const kosong = v => v === null || v === undefined || v === ''
const tampilkan = data => {
  notif.value = data
  notifTampil.value = true
}

// ---------------------------------------------------------------- Memuat data
const muatEkskul = async () => {
  loading.value.ekskul = true
  try {
    const data = await $api('/nilai-ekskul', { query: dasar })
    daftarEkskul.value = data.ekskul
    predikat.value = data.predikat
    if (daftarEkskul.value.length === 1)
      pilihEkskul(daftarEkskul.value[0].ekstrakurikuler_id)
  } catch (error) {
    pesanGalat.value = error?.data?.message || 'Daftar ekstrakurikuler tidak dapat dimuat.'
  } finally {
    loading.value.ekskul = false
  }
}
onMounted(muatEkskul)

const muatSiswa = async () => {
  loading.value.siswa = true
  try {
    const data = await $api('/nilai-ekskul/siswa', { query: { ...dasar, ekstrakurikuler_id: ekskulId.value } })
    ekskul.value = data.ekskul
    siswa.value = data.siswa
    const n = {}
    const d = {}
    const a = {}
    data.siswa.forEach(s => {
      n[id(s)] = s.nilai ?? null
      d[id(s)] = s.deskripsi_ekskul ?? ''
      a[id(s)] = { nilai: n[id(s)], deskripsi: d[id(s)] }
    })
    nilai.value = n
    deskripsi.value = d
    asli.value = a
    terpilih.value = []
  } catch (error) {
    siswa.value = []
    tampilkan({ color: 'error', title: 'Gagal!', text: error?.data?.message || 'Data siswa tidak dapat dimuat.' })
  } finally {
    loading.value.siswa = false
  }
}

const pilihEkskul = async val => {
  if (val === ekskulId.value && siswa.value.length)
    return
  if (jumlahBerubah.value && !window.confirm(`${jumlahBerubah.value} perubahan belum disimpan dan akan hilang. Lanjutkan?`))
    return
  ekskulId.value = val
  cari.value = ''
  saringKelas.value = null
  saringStatus.value = null
  siswa.value = []
  ekskul.value = null
  if (val)
    await muatSiswa()
}

// ---------------------------------------------------------------- Status & penyaring
const berubah = k => (nilai.value[k] ?? null) !== (asli.value[k]?.nilai ?? null)
  || bersih(deskripsi.value[k]) !== bersih(asli.value[k]?.deskripsi)
const jumlahBerubah = computed(() => siswa.value.filter(s => berubah(id(s))).length)
const jumlahDinilai = computed(() => siswa.value.filter(s => !kosong(nilai.value[id(s)])).length)
const daftarKelas = computed(() => [...new Set(siswa.value.map(s => s.kelas || 'Tanpa kelas'))])
const siswaTampil = computed(() => {
  const kata = cari.value?.trim().toLowerCase()
  return siswa.value.filter(s => {
    if (kata && !`${s.nama} ${s.nisn ?? ''}`.toLowerCase().includes(kata))
      return false
    if (saringKelas.value && (s.kelas || 'Tanpa kelas') !== saringKelas.value)
      return false
    if (saringStatus.value === 'belum' && !kosong(nilai.value[id(s)]))
      return false
    if (saringStatus.value === 'tanpa-deskripsi' && (kosong(nilai.value[id(s)]) || bersih(deskripsi.value[id(s)])))
      return false
    if (saringStatus.value === 'berubah' && !berubah(id(s)))
      return false
    return true
  })
})
const namaPredikat = v => predikat.value.find(p => p.value === v)?.title

// ---------------------------------------------------------------- Pilihan siswa
const pilihTampil = () => {
  terpilih.value = [...new Set([...terpilih.value, ...siswaTampil.value.map(id)])]
}
const pilihBelumDinilai = () => {
  terpilih.value = siswa.value.map(id).filter(k => kosong(nilai.value[k]))
}
const batalPilih = () => {
  terpilih.value = []
}
const semuaTampilTerpilih = computed(() => siswaTampil.value.length > 0 && siswaTampil.value.every(s => terpilih.value.includes(id(s))))
const sebagianTampilTerpilih = computed(() => !semuaTampilTerpilih.value && siswaTampil.value.some(s => terpilih.value.includes(id(s))))
const togelTampil = () => {
  if (semuaTampilTerpilih.value) {
    const tampil = new Set(siswaTampil.value.map(id))
    terpilih.value = terpilih.value.filter(k => !tampil.has(k))
  } else {
    pilihTampil()
  }
}

// ---------------------------------------------------------------- Deskripsi otomatis
// Nama panggilan: kata pertama, kecuali singkatan / "Muhammad" dsb. → kata kedua (sama dengan Catatan Wali Kelas).
const namaDepan = nama => {
  const kata = (nama ?? '').trim().split(/\s+/)
  let depan = kata[0] ?? ''
  if (kata[1] && (depan.replace(/\./g, '').length <= 2 || /^(muh|muhamm?ad|moh|moch|mochamm?ad|mohamm?ad)\.?$/i.test(depan)))
    depan = kata[1]
  return depan.toLowerCase().replace(/(^|[-'])(\S)/g, (_, a, b) => a + b.toUpperCase())
}
const isiPenanda = (teks, s) => bersih(teks)
  .split(PENANDA.nama).join(namaDepan(s?.nama))
  .split(PENANDA.ekskul).join(ekskul.value?.nama_ekskul ?? '')
const kalimatOtomatis = (v, s) => (kosong(v) ? '' : isiPenanda(kalimat.value[v], s))

// Ganti predikat di satu baris: deskripsi ikut diganti bila masih kosong / masih kalimat otomatis predikat sebelumnya.
const gantiNilai = (s, v) => {
  const k = id(s)
  const sebelum = nilai.value[k]
  nilai.value[k] = kosong(v) ? null : v
  const d = bersih(deskripsi.value[k])
  if (!d || d === kalimatOtomatis(sebelum, s))
    deskripsi.value[k] = kalimatOtomatis(nilai.value[k], s)
}

watch(kalimat, val => localStorage.setItem(KUNCI_KALIMAT, JSON.stringify(val)), { deep: true })
const kalimatAwal = () => {
  kalimat.value = { ...KALIMAT_BAWAAN }
}

// ---------------------------------------------------------------- Isi massal
const sisipkan = penanda => {
  const el = refTeksMassal.value?.$el?.querySelector('textarea')
  const teks = massal.value.deskripsi ?? ''
  const posisi = el ? el.selectionStart : teks.length
  massal.value.deskripsi = teks.slice(0, posisi) + penanda + teks.slice(posisi)
  nextTick(() => {
    el?.focus()
    el?.setSelectionRange(posisi + penanda.length, posisi + penanda.length)
  })
}
const contohSiswa = computed(() => siswa.value.find(s => terpilih.value.includes(id(s))) ?? siswa.value[0])
const pratinjauMassal = computed(() => {
  if (bersih(massal.value.deskripsi))
    return isiPenanda(massal.value.deskripsi, contohSiswa.value)
  if (!kosong(massal.value.nilai))
    return kalimatOtomatis(massal.value.nilai, contohSiswa.value)
  return ''
})
const bisaTerapkan = computed(() => terpilih.value.length && (!kosong(massal.value.nilai) || bersih(massal.value.deskripsi)))
const sudahDinilai = k => !kosong(nilai.value[k]) || bersih(deskripsi.value[k])
const terapkan = () => {
  const terisi = terpilih.value.filter(sudahDinilai).length
  if (terisi) {
    dialogTimpa.value = { tampil: true, terisi }
    return
  }
  isiKe(terpilih.value)
}
const terapkanDenganPilihan = timpa => {
  dialogTimpa.value.tampil = false
  isiKe(timpa ? terpilih.value : terpilih.value.filter(k => !sudahDinilai(k)))
}
const isiKe = ids => {
  const perId = Object.fromEntries(siswa.value.map(s => [id(s), s]))
  ids.forEach(k => {
    const s = perId[k]
    if (!kosong(massal.value.nilai))
      nilai.value[k] = massal.value.nilai
    if (bersih(massal.value.deskripsi))
      deskripsi.value[k] = isiPenanda(massal.value.deskripsi, s)
    else if (!kosong(nilai.value[k]))
      deskripsi.value[k] = kalimatOtomatis(nilai.value[k], s)
  })
  tampilkan({
    color: 'success',
    title: 'Diterapkan',
    text: `Diisikan ke ${ids.length} siswa. Periksa bila perlu, lalu tekan Simpan.`,
  })
}
// Buat ulang deskripsi terpilih dari predikat masing-masing (kalimat otomatis).
const deskripsiDariPredikat = () => {
  let jumlah = 0
  const perId = Object.fromEntries(siswa.value.map(s => [id(s), s]))
  terpilih.value.forEach(k => {
    if (!kosong(nilai.value[k])) {
      deskripsi.value[k] = kalimatOtomatis(nilai.value[k], perId[k])
      jumlah++
    }
  })
  tampilkan({
    color: jumlah ? 'success' : 'warning',
    title: jumlah ? 'Diterapkan' : 'Belum ada predikat',
    text: jumlah
      ? `Deskripsi ${jumlah} siswa dibuat dari predikatnya. Periksa bila perlu, lalu tekan Simpan.`
      : 'Siswa terpilih belum punya predikat. Pilih predikatnya dulu.',
  })
}
const kosongkanTerpilih = () => {
  terpilih.value.forEach(k => {
    nilai.value[k] = null
    deskripsi.value[k] = ''
  })
}
const batalkanPerubahan = () => {
  Object.entries(asli.value).forEach(([k, a]) => {
    nilai.value[k] = a.nilai
    deskripsi.value[k] = a.deskripsi
  })
}

// ---------------------------------------------------------------- Simpan
const simpan = async () => {
  const kirimNilai = {}
  const kirimDeskripsi = {}
  siswa.value.filter(s => berubah(id(s))).forEach(s => {
    kirimNilai[id(s)] = nilai.value[id(s)] ?? null
    kirimDeskripsi[id(s)] = bersih(deskripsi.value[id(s)])
  })
  const tanpaPredikat = Object.keys(kirimNilai).filter(k => kosong(kirimNilai[k]) && kirimDeskripsi[k]).length
  if (tanpaPredikat) {
    tampilkan({
      color: 'warning',
      title: 'Predikat belum dipilih',
      text: `${tanpaPredikat} siswa punya deskripsi tetapi belum ada predikat. Pilih predikatnya (deskripsi tanpa predikat tidak disimpan).`,
    })
    saringStatus.value = 'berubah'
    return
  }
  loading.value.simpan = true
  try {
    const data = await $api('/nilai-ekskul/simpan', {
      method: 'POST',
      body: { ...dasar, ekstrakurikuler_id: ekskulId.value, nilai: kirimNilai, deskripsi: kirimDeskripsi },
    })
    Object.keys(kirimNilai).forEach(k => {
      deskripsi.value[k] = kirimDeskripsi[k]
      asli.value[k] = { nilai: kirimNilai[k], deskripsi: kirimDeskripsi[k] }
    })
    const e = daftarEkskul.value.find(x => x.ekstrakurikuler_id === ekskulId.value)
    if (e)
      e.dinilai = jumlahDinilai.value
    if (saringStatus.value === 'berubah')
      saringStatus.value = null
    tampilkan(data)
  } catch (error) {
    tampilkan({ color: 'error', title: 'Gagal!', text: error?.data?.message || 'Nilai gagal disimpan. Coba lagi.' })
  } finally {
    loading.value.simpan = false
  }
}

// Cegah perubahan hilang karena pindah halaman / menutup tab.
const peringatanTutup = e => {
  if (jumlahBerubah.value) {
    e.preventDefault()
    e.returnValue = ''
  }
}
onMounted(() => window.addEventListener('beforeunload', peringatanTutup))
onBeforeUnmount(() => window.removeEventListener('beforeunload', peringatanTutup))
onBeforeRouteLeave(() => {
  if (jumlahBerubah.value)
    return window.confirm(`${jumlahBerubah.value} perubahan belum disimpan. Tinggalkan halaman ini?`)
})

const headers = [
  { title: '', key: 'pilih', sortable: false, width: 52 },
  { title: 'Nama Peserta Didik', key: 'nama' },
  { title: 'Kelas', key: 'kelas', width: 120 },
  { title: 'Predikat', key: 'nilai', sortable: false, width: 220 },
  { title: 'Deskripsi', key: 'deskripsi', sortable: false },
]
</script>

<template>
  <VCard class="overflow-visible">
    <VCardItem class="pb-4">
      <VCardTitle>Nilai Ekstrakurikuler (Semua Siswa)</VCardTitle>
      <VCardSubtitle class="text-wrap">
        Semua anggota ekskul tampil sekaligus tanpa memilih kelas. Halaman per kelas tetap ada di menu Nilai
        Ekstrakurikuler.
      </VCardSubtitle>
    </VCardItem>
    <VDivider />

    <VCardText v-if="pesanGalat">
      <VAlert type="error" variant="tonal">{{ pesanGalat }}</VAlert>
    </VCardText>

    <template v-else>
      <VCardText>
        <VRow>
          <VCol cols="12" md="7">
            <AppAutocomplete :model-value="ekskulId" label="Ekstrakurikuler" placeholder="== Pilih Ekstrakurikuler =="
              :items="daftarEkskul" item-value="ekstrakurikuler_id" item-title="nama_ekskul" :loading="loading.ekskul"
              :disabled="loading.ekskul || loading.simpan" no-data-text="Anda belum menjadi pembina ekstrakurikuler di semester ini"
              @update:model-value="pilihEkskul">
              <template #item="{ props: p, item }">
                <VListItem v-bind="p">
                  <template #append>
                    <VChip size="small" :color="item.raw.siswa && item.raw.dinilai >= item.raw.siswa ? 'success' : 'warning'"
                      variant="tonal">
                      {{ item.raw.dinilai }}/{{ item.raw.siswa }} dinilai
                    </VChip>
                  </template>
                  <VListItemSubtitle v-if="item.raw.pembina">Pembina: {{ item.raw.pembina }}</VListItemSubtitle>
                </VListItem>
              </template>
            </AppAutocomplete>
          </VCol>
          <VCol cols="12" md="5" class="d-flex align-end">
            <AppTextField :model-value="$semester.nama" label="Tahun Pelajaran" disabled />
          </VCol>
        </VRow>
      </VCardText>

      <VCardText v-if="loading.siswa" class="text-center">
        <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
      </VCardText>

      <VCardText v-else-if="ekskulId && !siswa.length">
        <VAlert type="info" variant="tonal">Belum ada anggota di ekstrakurikuler ini. Anggota diatur di Dapodik / menu
          Ekstrakurikuler, lalu sinkron.</VAlert>
      </VCardText>

      <template v-else-if="siswa.length">
        <VDivider />
        <!-- Ringkasan -->
        <VCardText class="d-flex flex-wrap gap-2 pb-0">
          <VChip color="primary" variant="tonal" prepend-icon="tabler-users">{{ siswa.length }} anggota</VChip>
          <VChip :color="jumlahDinilai === siswa.length ? 'success' : 'warning'" variant="tonal" prepend-icon="tabler-check">
            {{ jumlahDinilai }} sudah dinilai
          </VChip>
          <VChip v-if="siswa.length - jumlahDinilai" color="error" variant="tonal" prepend-icon="tabler-clock">
            {{ siswa.length - jumlahDinilai }} belum dinilai
          </VChip>
          <VChip color="secondary" variant="tonal" prepend-icon="tabler-school">{{ daftarKelas.length }} kelas</VChip>
        </VCardText>

        <!-- Isi massal -->
        <VCardText>
          <div class="massal pa-4 rounded">
            <div class="d-flex align-center gap-2 mb-1">
              <VIcon icon="tabler-users-group" color="primary" />
              <h6 class="text-h6">Isi Massal</h6>
            </div>
            <p class="text-body-2 mb-3">
              Centang siswa di tabel, pilih predikat dan/atau tulis deskripsi, lalu terapkan. Bila deskripsi dikosongkan,
              deskripsi dibuat otomatis dari predikat. <code>{nama}</code> diganti nama depan siswa,
              <code>{ekskul}</code> diganti nama ekskul.
            </p>
            <VRow>
              <VCol cols="12" md="3">
                <AppSelect v-model="massal.nilai" label="Predikat" placeholder="Tidak diubah" :items="predikat" clearable
                  clear-icon="tabler-x" />
              </VCol>
              <VCol cols="12" md="9">
                <AppTextarea ref="refTeksMassal" v-model="massal.deskripsi" label="Deskripsi" rows="1" auto-grow
                  placeholder="Kosongkan untuk deskripsi otomatis dari predikat. Contoh: {nama} rajin berlatih dalam kegiatan {ekskul}" />
              </VCol>
            </VRow>
            <div v-if="pratinjauMassal" class="text-caption text-medium-emphasis mt-2">
              Contoh hasil: <em>{{ pratinjauMassal }}</em>
            </div>
            <div class="d-flex flex-wrap align-center gap-2 mt-3">
              <VBtn size="small" variant="tonal" color="secondary" class="text-none" prepend-icon="tabler-user-plus"
                @click="sisipkan(PENANDA.nama)">
                Sisipkan {nama}
              </VBtn>
              <VBtn size="small" variant="tonal" color="secondary" class="text-none" prepend-icon="tabler-ball-football"
                @click="sisipkan(PENANDA.ekskul)">
                Sisipkan {ekskul}
              </VBtn>
              <VBtn size="small" variant="text" class="text-none" prepend-icon="tabler-settings" @click="aturKalimat = !aturKalimat">
                Atur kalimat otomatis
              </VBtn>
              <VSpacer />
              <VBtn size="small" variant="text" color="error" prepend-icon="tabler-eraser" :disabled="!terpilih.length"
                @click="kosongkanTerpilih">
                Kosongkan terpilih
              </VBtn>
              <VBtn size="small" variant="tonal" class="text-none" prepend-icon="tabler-wand" :disabled="!terpilih.length"
                @click="deskripsiDariPredikat">
                Deskripsi otomatis dari predikat
              </VBtn>
              <VBtn size="small" color="primary" class="text-none" prepend-icon="tabler-copy-check" :disabled="!bisaTerapkan"
                @click="terapkan">
                Terapkan ke {{ terpilih.length }} siswa terpilih
              </VBtn>
            </div>
            <VExpandTransition>
              <div v-show="aturKalimat" class="mt-4">
                <VDivider class="mb-4" />
                <p class="text-body-2 mb-3">
                  Kalimat deskripsi otomatis untuk tiap predikat (tersimpan di browser ini). Dipakai saat predikat dipilih
                  di tabel dan saat Isi Massal tanpa deskripsi.
                </p>
                <VRow dense>
                  <VCol v-for="p in predikat" :key="p.value" cols="12" md="6">
                    <AppTextField v-model="kalimat[p.value]" :label="p.title" />
                  </VCol>
                </VRow>
                <VBtn size="small" variant="text" class="mt-2" prepend-icon="tabler-restore" @click="kalimatAwal">
                  Kembalikan kalimat bawaan
                </VBtn>
              </div>
            </VExpandTransition>
          </div>
        </VCardText>

        <!-- Penyaring & pilihan cepat -->
        <VCardText class="pt-0">
          <VRow>
            <VCol cols="12" md="4">
              <AppTextField v-model="cari" placeholder="Cari nama / NISN" prepend-inner-icon="tabler-search" clearable
                clear-icon="tabler-x" />
            </VCol>
            <VCol cols="6" md="4">
              <AppSelect v-model="saringKelas" :items="daftarKelas" placeholder="Semua kelas" clearable clear-icon="tabler-x" />
            </VCol>
            <VCol cols="6" md="4">
              <AppSelect v-model="saringStatus" placeholder="Semua status" clearable clear-icon="tabler-x" :items="[
                { value: 'belum', title: 'Belum dinilai' },
                { value: 'tanpa-deskripsi', title: 'Ada predikat, deskripsi kosong' },
                { value: 'berubah', title: 'Belum disimpan' },
              ]" />
            </VCol>
          </VRow>
          <div class="d-flex flex-wrap align-center gap-2 mt-4">
            <span class="text-body-2 me-1">Pilih:</span>
            <VBtn size="small" variant="outlined" @click="pilihTampil">Semua yang tampil ({{ siswaTampil.length }})</VBtn>
            <VBtn size="small" variant="outlined" @click="pilihBelumDinilai">Yang belum dinilai</VBtn>
            <VBtn size="small" variant="text" :disabled="!terpilih.length" @click="batalPilih">Batal pilih</VBtn>
            <VSpacer />
            <VChip v-if="terpilih.length" size="small" color="primary" variant="tonal">
              {{ terpilih.length }} siswa dipilih
            </VChip>
          </div>
        </VCardText>

        <VDataTable :headers="headers" :items="siswaTampil" item-value="anggota_rombel_id" :items-per-page="50"
          :items-per-page-options="[25, 50, 100, { value: -1, title: 'Semua' }]" class="tabel-ekskul"
          no-data-text="Tidak ada siswa yang cocok dengan penyaring">
          <template #header.pilih>
            <VCheckbox :model-value="semuaTampilTerpilih" :indeterminate="sebagianTampilTerpilih" hide-details
              density="compact" @update:model-value="togelTampil" />
          </template>
          <template #item="{ item }">
            <tr :class="{ 'baris-terpilih': terpilih.includes(id(item)) }">
              <td>
                <VCheckbox v-model="terpilih" :value="id(item)" hide-details density="compact" />
              </td>
              <td>
                <ProfileSiswa :item="item" />
              </td>
              <td class="text-body-2">{{ item.kelas || '-' }}</td>
              <td class="py-2 kolom-predikat">
                <AppSelect :model-value="nilai[id(item)]" :items="predikat" placeholder="Pilih" clearable
                  clear-icon="tabler-x" hide-details @update:model-value="v => gantiNilai(item, v)" />
              </td>
              <td class="py-2">
                <AppTextarea v-model="deskripsi[id(item)]" rows="1" auto-grow hide-details
                  :placeholder="nilai[id(item)] ? '' : 'Pilih predikat dulu'" />
                <div v-if="berubah(id(item))" class="text-caption text-warning mt-1">
                  <VIcon icon="tabler-point-filled" size="14" /> belum disimpan
                  <template v-if="(asli[id(item)]?.nilai ?? null) !== (nilai[id(item)] ?? null)">
                    ({{ namaPredikat(asli[id(item)]?.nilai) || 'kosong' }} → {{ namaPredikat(nilai[id(item)]) || 'kosong' }})
                  </template>
                </div>
              </td>
            </tr>
          </template>
        </VDataTable>

        <!-- Bilah simpan menempel di bawah -->
        <div class="bilah-simpan d-flex flex-wrap align-center gap-3 px-6 py-3">
          <span v-if="jumlahBerubah" class="text-body-2 text-warning font-weight-medium">
            <VIcon icon="tabler-alert-circle" size="18" /> {{ jumlahBerubah }} perubahan belum disimpan
          </span>
          <span v-else class="text-body-2 text-medium-emphasis">Semua nilai sudah tersimpan</span>
          <VSpacer />
          <VBtn variant="text" color="secondary" :disabled="!jumlahBerubah || loading.simpan" @click="batalkanPerubahan">
            Batalkan perubahan
          </VBtn>
          <VBtn prepend-icon="tabler-device-floppy" :loading="loading.simpan" :disabled="!jumlahBerubah || loading.simpan"
            @click="simpan">
            Simpan
          </VBtn>
        </div>
      </template>
    </template>

    <VDialog v-model="dialogTimpa.tampil" max-width="460">
      <VCard title="Sebagian siswa sudah punya nilai">
        <VCardText>
          <strong>{{ dialogTimpa.terisi }}</strong> dari {{ terpilih.length }} siswa terpilih sudah memiliki predikat atau
          deskripsi. Timpa nilai mereka, atau isi siswa yang masih kosong saja?
        </VCardText>
        <VCardActions class="flex-wrap">
          <VBtn variant="text" @click="dialogTimpa.tampil = false">Batal</VBtn>
          <VSpacer />
          <VBtn variant="tonal" color="primary" @click="terapkanDenganPilihan(false)">Hanya yang kosong</VBtn>
          <VBtn variant="elevated" color="warning" @click="terapkanDenganPilihan(true)">Timpa semua</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
    <AlertDialog v-model:isDialogVisible="notifTampil" :confirm-color="notif.color" :confirm-title="notif.title"
      :confirm-msg="notif.text" />
  </VCard>
</template>

<style scoped>
.massal {
  border: 1px dashed rgba(var(--v-theme-primary), 0.45);
  background: rgba(var(--v-theme-primary), 0.04);
}

.kolom-predikat {
  min-inline-size: 200px;
}

.baris-terpilih {
  background: rgba(var(--v-theme-primary), 0.06);
}

.tabel-ekskul :deep(td) {
  vertical-align: top;
}

.tabel-ekskul :deep(td:nth-child(-n+3)) {
  padding-block-start: 14px !important;
}

.bilah-simpan {
  position: sticky;
  z-index: 2;
  /* di atas footer tema yang juga menempel (tinggi ±56 px + jarak) */
  inset-block-end: 66px;
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-end-end-radius: inherit;
  border-end-start-radius: inherit;
  background: rgb(var(--v-theme-surface));
}
</style>
