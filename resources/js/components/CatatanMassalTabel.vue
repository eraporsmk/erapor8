<script setup>
/**
 * Tabel catatan per siswa untuk Wali Kelas → Catatan Wali Kelas & Kokurikuler (isi kedua halaman sama, beda jenis).
 * "Isi Massal": centang siswa → tulis satu catatan → Terapkan. {nama} diganti nama depan tiap siswa.
 * Hasil masuk ke kotak isian dulu (belum tersimpan) supaya masih bisa diedit per siswa, lalu Simpan sekali.
 * Backend: WalasController::simpanCatatanWali (isian kosong = catatan dihapus).
 */
const props = defineProps({
  jenis: { type: String, required: true }, // 'catatan_walas' | 'kokurikuler' (aksi & type catatan_wali)
  judul: { type: String, required: true },
})

const PENANDA = '{nama}'
const dasar = {
  user_id: $user.user_id,
  guru_id: $user.guru_id,
  sekolah_id: $user.sekolah_id,
  semester_id: $semester.semester_id,
  periode_aktif: $semester.nama,
  aksi: props.jenis,
}
const loading = ref({ body: true, simpan: false })
const siswa = ref([])
const rombel = ref(null)
const isNewPpa = ref(true)
const isian = ref({}) // anggota_rombel_id → teks di layar
const asli = ref({}) // anggota_rombel_id → teks tersimpan di server
const terpilih = ref([]) // anggota_rombel_id
const teksMassal = ref('')
const refTeksMassal = ref()
const dialogTimpa = ref({ tampil: false, terisi: 0 })
const notifTampil = ref(false)
const notif = ref({ color: '', title: '', text: '' })

const idSiswa = item => item.anggota_rombel.anggota_rombel_id
const bersih = teks => (teks ?? '').trim()

const muat = async () => {
  loading.value.body = true
  try {
    const data = await $api('/walas', { query: dasar })
    rombel.value = data.rombel
    isNewPpa.value = data.is_new_ppa
    siswa.value = data.data_siswa ?? []
    const peta = {}
    siswa.value.forEach(item => {
      peta[idSiswa(item)] = item.anggota_rombel[props.jenis]?.uraian_deskripsi ?? ''
    })
    asli.value = { ...peta }
    isian.value = { ...peta }
    terpilih.value = []
  } catch (error) {
    tampilkan({ color: 'error', title: 'Gagal!', text: 'Data siswa tidak dapat dimuat.' })
  } finally {
    loading.value.body = false
  }
}
onMounted(muat)

const tampilkan = data => {
  notif.value = data
  notifTampil.value = true
}

// Nama panggilan: kata pertama, kecuali singkatan / "Muhammad" dsb. → kata kedua. "ANISA NUR" → "Anisa".
const namaDepan = nama => {
  const kata = (nama ?? '').trim().split(/\s+/)
  let depan = kata[0] ?? ''
  if (kata[1] && (depan.replace(/\./g, '').length <= 2 || /^(muh|muhamm?ad|moh|moch|mochamm?ad|mohamm?ad)\.?$/i.test(depan)))
    depan = kata[1]
  return depan.toLowerCase().replace(/(^|[-'])(\S)/g, (_, a, b) => a + b.toUpperCase())
}

const jumlahTerisi = computed(() => siswa.value.filter(item => bersih(isian.value[idSiswa(item)])).length)
const berubah = id => bersih(isian.value[id]) !== bersih(asli.value[id])
const jumlahBerubah = computed(() => siswa.value.filter(item => berubah(idSiswa(item))).length)

// Pilihan siswa
const semuaTerpilih = computed(() => siswa.value.length > 0 && terpilih.value.length === siswa.value.length)
const sebagianTerpilih = computed(() => terpilih.value.length > 0 && !semuaTerpilih.value)
const pilihSemua = () => {
  terpilih.value = siswa.value.map(idSiswa)
}
const pilihKosong = () => {
  terpilih.value = siswa.value.map(idSiswa).filter(id => !bersih(isian.value[id]))
}
const batalPilih = () => {
  terpilih.value = []
}
const togelSemua = () => (semuaTerpilih.value ? batalPilih() : pilihSemua())

// Isi massal
const sisipkanNama = () => {
  const el = refTeksMassal.value?.$el?.querySelector('textarea')
  const teks = teksMassal.value ?? ''
  const posisi = el ? el.selectionStart : teks.length
  teksMassal.value = teks.slice(0, posisi) + PENANDA + teks.slice(posisi)
  nextTick(() => {
    el?.focus()
    el?.setSelectionRange(posisi + PENANDA.length, posisi + PENANDA.length)
  })
}
const contohNama = computed(() => {
  const item = siswa.value.find(i => terpilih.value.includes(idSiswa(i))) ?? siswa.value[0]
  return item ? namaDepan(item.nama) : 'Anisa'
})
const pratinjauMassal = computed(() => bersih(teksMassal.value).split(PENANDA).join(contohNama.value))
const isiKe = ids => {
  const itemPerId = Object.fromEntries(siswa.value.map(item => [idSiswa(item), item]))
  ids.forEach(id => {
    isian.value[id] = bersih(teksMassal.value).split(PENANDA).join(namaDepan(itemPerId[id]?.nama))
  })
  return ids.length
}
const terapkan = () => {
  const sudahTerisi = terpilih.value.filter(id => bersih(isian.value[id])).length
  if (sudahTerisi) {
    dialogTimpa.value = { tampil: true, terisi: sudahTerisi }
    return
  }
  selesaiTerapkan(isiKe(terpilih.value))
}
const terapkanDenganPilihan = timpa => {
  dialogTimpa.value.tampil = false
  const ids = timpa ? terpilih.value : terpilih.value.filter(id => !bersih(isian.value[id]))
  selesaiTerapkan(isiKe(ids))
}
const selesaiTerapkan = jumlah => {
  tampilkan({
    color: 'success',
    title: 'Diterapkan',
    text: `Catatan diisikan ke ${jumlah} siswa. Periksa bila perlu, lalu tekan Simpan.`,
  })
}
const kosongkanTerpilih = () => {
  terpilih.value.forEach(id => {
    isian.value[id] = ''
  })
}
const batalkanPerubahan = () => {
  isian.value = { ...asli.value }
}

const simpan = async () => {
  loading.value.simpan = true
  try {
    const data = await $api('/walas/save', {
      method: 'POST',
      body: { ...dasar, uraian_deskripsi: isian.value },
    })
    if (data.color === 'success') {
      siswa.value.forEach(item => {
        isian.value[idSiswa(item)] = bersih(isian.value[idSiswa(item)])
      })
      asli.value = { ...isian.value }
    }
    tampilkan(data)
  } catch (error) {
    tampilkan({ color: 'error', title: 'Gagal!', text: 'Catatan gagal disimpan. Coba lagi.' })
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
</script>

<template>
  <VCard class="overflow-visible">
    <VCardItem class="pb-4">
      <VCardTitle>{{ judul }}</VCardTitle>
      <VCardSubtitle v-if="!loading.body && siswa.length">
        {{ rombel?.nama }} · {{ jumlahTerisi }} dari {{ siswa.length }} siswa sudah terisi
      </VCardSubtitle>
    </VCardItem>
    <VDivider />

    <VCardText v-if="loading.body" class="text-center">
      <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
    </VCardText>

    <VCardText v-else-if="!isNewPpa">
      <VAlert color="error" class="text-center my-4" variant="tonal">
        <h2 class="mt-4 mb-4">Fitur ditutup!</h2>
        <p>Fitur {{ judul }} hanya untuk <strong>PPA Revisi</strong></p>
      </VAlert>
    </VCardText>

    <VCardText v-else-if="!siswa.length">
      <VAlert type="info" variant="tonal">Belum ada siswa di rombel wali kelas Anda.</VAlert>
    </VCardText>

    <template v-else>
      <!-- Isi massal -->
      <VCardText>
        <div class="massal pa-4 rounded">
          <div class="d-flex align-center gap-2 mb-1">
            <VIcon icon="tabler-users-group" color="primary" />
            <h6 class="text-h6">Isi Massal</h6>
          </div>
          <p class="text-body-2 mb-3">
            Centang siswa di tabel, tulis satu catatan, lalu terapkan. Tulisan <code>{nama}</code> otomatis diganti
            nama depan tiap siswa.
          </p>
          <AppTextarea ref="refTeksMassal" v-model="teksMassal" rows="3" auto-grow
            placeholder="Contoh: {nama} aktif dan bertanggung jawab dalam kegiatan kelompok. Pertahankan semangatmu!" />
          <div v-if="teksMassal?.includes('{nama}')" class="text-caption text-medium-emphasis mt-1">
            Contoh hasil: <em>{{ pratinjauMassal }}</em>
          </div>
          <div class="d-flex flex-wrap align-center gap-2 mt-3">
            <VBtn size="small" variant="tonal" color="secondary" class="text-none" prepend-icon="tabler-user-plus" @click="sisipkanNama">
              Sisipkan {nama}
            </VBtn>
            <VSpacer />
            <VBtn size="small" variant="text" color="error" prepend-icon="tabler-eraser" :disabled="!terpilih.length"
              @click="kosongkanTerpilih">
              Kosongkan terpilih
            </VBtn>
            <VBtn size="small" color="primary" class="text-none" prepend-icon="tabler-copy-check"
              :disabled="!terpilih.length || !teksMassal?.trim()" @click="terapkan">
              Terapkan ke {{ terpilih.length }} siswa terpilih
            </VBtn>
          </div>
        </div>
      </VCardText>

      <!-- Pilihan cepat -->
      <VCardText class="d-flex flex-wrap align-center gap-2 pt-0">
        <span class="text-body-2 me-1">Pilih:</span>
        <VBtn size="small" variant="outlined" @click="pilihSemua">Semua</VBtn>
        <VBtn size="small" variant="outlined" @click="pilihKosong">Yang masih kosong</VBtn>
        <VBtn size="small" variant="text" :disabled="!terpilih.length" @click="batalPilih">Batal pilih</VBtn>
        <VSpacer />
        <VChip v-if="terpilih.length" size="small" color="primary" variant="tonal">
          {{ terpilih.length }} siswa dipilih
        </VChip>
      </VCardText>

      <VTable class="tabel-catatan">
        <thead>
          <tr>
            <th class="kolom-centang">
              <VCheckbox :model-value="semuaTerpilih" :indeterminate="sebagianTerpilih" hide-details density="compact"
                @update:model-value="togelSemua" />
            </th>
            <th style="width: 32%">Nama Peserta Didik</th>
            <th>{{ jenis === 'kokurikuler' ? 'Deskripsi Kokurikuler' : 'Catatan Wali Kelas' }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in siswa" :key="idSiswa(item)"
            :class="{ 'baris-terpilih': terpilih.includes(idSiswa(item)) }">
            <td class="kolom-centang">
              <VCheckbox v-model="terpilih" :value="idSiswa(item)" hide-details density="compact" />
            </td>
            <td>
              <ProfileSiswa :item="item" />
            </td>
            <td class="py-3">
              <AppTextarea v-model="isian[idSiswa(item)]" rows="2" auto-grow hide-details />
              <div v-if="berubah(idSiswa(item))" class="text-caption text-warning mt-1">
                <VIcon icon="tabler-point-filled" size="14" /> belum disimpan
              </div>
            </td>
          </tr>
        </tbody>
      </VTable>

      <!-- Bilah simpan menempel di bawah -->
      <div class="bilah-simpan d-flex flex-wrap align-center gap-3 px-6 py-3">
        <span v-if="jumlahBerubah" class="text-body-2 text-warning font-weight-medium">
          <VIcon icon="tabler-alert-circle" size="18" /> {{ jumlahBerubah }} perubahan belum disimpan
        </span>
        <span v-else class="text-body-2 text-medium-emphasis">Semua catatan sudah tersimpan</span>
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

    <VDialog v-model="dialogTimpa.tampil" max-width="460">
      <VCard title="Sebagian siswa sudah punya catatan">
        <VCardText>
          <strong>{{ dialogTimpa.terisi }}</strong> dari {{ terpilih.length }} siswa terpilih sudah memiliki catatan.
          Timpa catatan mereka, atau isi siswa yang masih kosong saja?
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

.kolom-centang {
  width: 52px;
  padding-inline-end: 0 !important;
}

.baris-terpilih {
  background: rgba(var(--v-theme-primary), 0.06);
}

.tabel-catatan td {
  vertical-align: top;
}

.tabel-catatan td:first-child,
.tabel-catatan td:nth-child(2) {
  padding-block-start: 14px;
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
