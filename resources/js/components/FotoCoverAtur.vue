<script setup>
// Pengaturan Umum → Pas Foto: ukuran & geser kotak pas foto di
// - cover  : halaman Identitas Peserta Didik (setting foto_rapor + foto_cover, FotoSiswa::tataCover()):
//            isi A4 180 mm, kolom TTD 90 mm + "Plh." 12,6 mm, celah 3 mm;
// - transkrip: Transkrip Nilai (setting transkrip_foto + transkrip_foto_atur, FotoSiswa::tataTranskrip()):
//            kolom TTD 42% (75,6 mm), celah 8 mm. Mati = tanpa kotak foto sama sekali.
// Nilai dalam mm; sketsa di sini memakai hitungan yang sama dengan PDF.
const props = defineProps({
  jenis: { type: String, default: 'cover' }, // cover | transkrip
  batas: { type: Object, default: () => ({ lebar: [20, 45], tinggi: [25, 60], x: [-40, 12], y: [-8, 30] }) },
  bawaan: { type: Object, default: () => ({ lebar: 30, tinggi: 40, x: 0, y: 0 }) },
  contoh: { type: Object, default: null }, // { peserta_didik_id, nama, kelas } untuk pratinjau PDF
})
const cover = defineModel({ type: Object, required: true }) // { lebar, tinggi, x, y }
const tampil = defineModel('tampil', { type: Boolean, default: false }) // setting foto_rapor
const emit = defineEmits(['notif'])

const TATA = {
  cover: { kanan: 90 + 12.6, celah: 3, jarakAtas: 8, ttdKiri: 90 - 1.3, garis: '… data peserta didik', judul: 'Identitas Peserta Didik' },
  transkrip: { kanan: 75.6, celah: 8, jarakAtas: 3.5, ttdKiri: 75.6 - 1, garis: '… tabel nilai & catatan', judul: 'Transkrip Nilai' },
}
const ISI = 180, TINGGI_SKETSA = 100
const tata = computed(() => TATA[props.jenis] ?? TATA.cover)
const transkrip = computed(() => props.jenis === 'transkrip')
const kunciRasio = ref(Math.abs(cover.value.tinggi * 3 - cover.value.lebar * 4) < 1)
const setengah = v => Math.round(v * 2) / 2
const jepit = (v, [min, max]) => Math.min(Math.max(v, min), max)

// Batas geser kiri bergantung lebar kotak (sama dengan FotoSiswa::batasCover / batasTranskrip)
const batasX = computed(() => [Math.max(props.batas.x[0], -Math.floor(ISI - tata.value.kanan - tata.value.celah - cover.value.lebar - 2)), props.batas.x[1]])
watch(batasX, b => { cover.value.x = jepit(cover.value.x, b) })

const ubahLebar = v => {
  cover.value.lebar = v
  if (kunciRasio.value) cover.value.tinggi = jepit(setengah(v * 4 / 3), props.batas.tinggi)
}
const ubahTinggi = v => {
  cover.value.tinggi = v
  if (kunciRasio.value) cover.value.lebar = jepit(setengah(v * 3 / 4), props.batas.lebar)
}
const ukuranSiap = [
  { label: '2 x 3', lebar: 20, tinggi: 30 },
  { label: '3 x 4', lebar: 30, tinggi: 40 },
  { label: '4 x 6', lebar: 40, tinggi: 60 },
]
const pakaiUkuran = u => {
  cover.value.lebar = u.lebar
  cover.value.tinggi = u.tinggi
  kunciRasio.value = u.lebar * 4 === u.tinggi * 3 // 2x3 & 4x6 bukan 3:4 — kunci dilepas agar slider tidak mengubahnya
}
const ukuranAktif = computed(() => ukuranSiap.find(u => u.lebar === cover.value.lebar && u.tinggi === cover.value.tinggi)?.label)
const kembalikan = () => {
  cover.value = { ...props.bawaan }
  kunciRasio.value = true
}
const angka = v => String(v).replace('.', ',')
const arahX = computed(() => cover.value.x === 0 ? 'tengah (bawaan)' : `${angka(Math.abs(cover.value.x))} mm ke ${cover.value.x > 0 ? 'kanan' : 'kiri'}`)
const arahY = computed(() => cover.value.y === 0 ? 'sejajar tanggal (bawaan)' : `${angka(Math.abs(cover.value.y))} mm ke ${cover.value.y > 0 ? 'bawah' : 'atas'}`)

// Sketsa: posisi dalam % lebar/tinggi area 180 x 100 mm
const pctX = mm => `${(mm / ISI) * 100}%`
const pctY = mm => `${(mm / TINGGI_SKETSA) * 100}%`
const gayaFoto = computed(() => ({
  left: pctX(ISI - tata.value.kanan - tata.value.celah + cover.value.x - cover.value.lebar),
  top: pctY(tata.value.jarakAtas + cover.value.y),
  width: pctX(cover.value.lebar),
  height: pctY(cover.value.tinggi),
}))
// Blok TTD kepala sekolah: 2 baris teks (±10 mm), ruang tanda tangan 22 mm, lalu nama
const gayaTtd = computed(() => ({ left: pctX(ISI - tata.value.ttdKiri), top: pctY(tata.value.jarakAtas + 1.3) }))
const gayaNama = computed(() => ({ left: pctX(ISI - tata.value.ttdKiri), top: pctY(tata.value.jarakAtas + 1.3 + 10 + 22) }))

// Simpan dulu (hanya setelan ini), lalu buka cover/transkrip siswa contoh. Jendela dibuka lebih dulu agar tidak diblokir browser.
const loadingPratinjau = ref(false)
const pratinjau = async () => {
  if (!props.contoh) return
  const jendela = window.open('', '_blank')
  loadingPratinjau.value = true
  try {
    const res = await $api('/setting/foto-cover', {
      method: 'POST',
      body: {
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
        ...(transkrip.value
          ? { transkrip_foto: tampil.value ? 1 : 0, transkrip_foto_atur: cover.value }
          : { foto_rapor: tampil.value ? 1 : 0, foto_cover: cover.value }),
      },
    })
    cover.value = { ...(transkrip.value ? res.transkrip_foto_atur : res.foto_cover) }
    const url = transkrip.value
      ? `/cetak/transkrip-nilai/${props.contoh.peserta_didik_id}/${$user.sekolah_id}`
      : `/cetak/rapor-cover/${props.contoh.peserta_didik_id}/${$user.sekolah_id}/${$semester.semester_id}`
    if (jendela) jendela.location.href = url
    else window.open(url, '_blank')
  } catch (error) {
    jendela?.close()
    emit('notif', { color: 'error', title: 'Gagal!', text: error?.data?.text ?? 'Pengaturan pas foto gagal disimpan.' })
  } finally {
    loadingPratinjau.value = false
  }
}
</script>

<template>
  <VCard variant="outlined">
    <VCardText>
      <VRow>
        <VCol cols="12" md="6">
          <VSwitch v-model="tampil" :label="transkrip ? 'Tampilkan pas foto di transkrip' : 'Tampilkan foto siswa di cover'"
            hide-details class="mb-1" />
          <p v-if="transkrip" class="text-caption text-medium-emphasis mb-4">
            Menyala: foto siswa dicetak di samping tanda tangan; siswa yang belum punya foto dicetak kotak kosong
            "Pas Foto" seukuran di bawah. Mati: transkrip tanpa kotak foto. Foto diunggah di Referensi → Peserta Didik.
            Foto besar (mis. 4 x 6) pada transkrip yang penuh membuat blok tanda tangan pindah ke halaman berikutnya.
          </p>
          <p v-else class="text-caption text-medium-emphasis mb-4">
            Bila mati atau siswa belum punya foto, dicetak kotak kosong "Pas Foto" seukuran di bawah. Foto diunggah di
            Referensi → Peserta Didik.
          </p>

          <div class="d-flex align-center flex-wrap gap-2 mb-2">
            <span class="text-body-2 me-1">Ukuran (cm):</span>
            <VChip v-for="u in ukuranSiap" :key="u.label" size="small" label
              :color="ukuranAktif === u.label ? 'primary' : undefined"
              :variant="ukuranAktif === u.label ? 'elevated' : 'tonal'" @click="pakaiUkuran(u)">
              {{ u.label }}
            </VChip>
            <VCheckbox v-model="kunciRasio" label="Kunci rasio 3:4" density="compact" hide-details class="ms-auto" />
          </div>

          <div class="text-body-2">Lebar <strong>{{ angka(cover.lebar) }} mm</strong></div>
          <VSlider :model-value="cover.lebar" :min="batas.lebar[0]" :max="batas.lebar[1]" :step="0.5" hide-details
            class="mb-2" @update:model-value="ubahLebar" />
          <div class="text-body-2">Tinggi <strong>{{ angka(cover.tinggi) }} mm</strong></div>
          <VSlider :model-value="cover.tinggi" :min="batas.tinggi[0]" :max="batas.tinggi[1]" :step="0.5" hide-details
            class="mb-2" @update:model-value="ubahTinggi" />

          <div class="text-body-2">Geser kiri / kanan: <strong>{{ arahX }}</strong></div>
          <VSlider v-model="cover.x" :min="batasX[0]" :max="batasX[1]" :step="0.5" hide-details class="mb-2"
            prepend-icon="tabler-arrow-left" append-icon="tabler-arrow-right" />
          <div class="text-body-2">Geser atas / bawah: <strong>{{ arahY }}</strong></div>
          <VSlider v-model="cover.y" :min="batas.y[0]" :max="batas.y[1]" :step="0.5" hide-details class="mb-3"
            prepend-icon="tabler-arrow-up" append-icon="tabler-arrow-down" />

          <div class="d-flex flex-wrap gap-2">
            <VBtn size="small" variant="tonal" color="secondary" prepend-icon="tabler-refresh" @click="kembalikan">
              Kembalikan Bawaan
            </VBtn>
            <VBtn size="small" color="primary" prepend-icon="tabler-file-type-pdf" :loading="loadingPratinjau"
              :disabled="!contoh || loadingPratinjau" @click="pratinjau">
              Simpan &amp; Pratinjau PDF
            </VBtn>
          </div>
          <p v-if="contoh" class="text-caption text-medium-emphasis mt-2 mb-0">
            Pratinjau memakai {{ transkrip ? 'transkrip' : 'cover' }} {{ contoh.nama }} ({{ contoh.kelas }}).
          </p>
        </VCol>
        <VCol cols="12" md="6">
          <div class="text-caption text-medium-emphasis mb-1">Sketsa bagian bawah halaman {{ tata.judul }}</div>
          <div class="sketsa-cover">
            <div class="sketsa-garis">{{ tata.garis }}</div>
            <div v-if="transkrip && !tampil" class="sketsa-mati">Pas foto tidak dicetak</div>
            <div class="sketsa-foto" :class="{ 'sketsa-foto-mati': transkrip && !tampil }" :style="gayaFoto">
              <span>Pas Foto<br>{{ angka(cover.lebar / 10) }} x {{ angka(cover.tinggi / 10) }}</span>
            </div>
            <div class="sketsa-ttd" :style="gayaTtd">Kota, tanggal<br>Kepala Sekolah</div>
            <div class="sketsa-ttd sketsa-ttd-nama" :style="gayaNama"><u>Nama Kepala Sekolah</u><br>NIP.</div>
          </div>
        </VCol>
      </VRow>
    </VCardText>
  </VCard>
</template>

<style scoped>
.sketsa-cover {
  position: relative;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  aspect-ratio: 180 / 100;
  background: #fff;
  color: #2f2b3d;
  font-size: 10px;
  inline-size: 100%;
  line-height: 1.3;
}

.sketsa-garis {
  position: absolute;
  padding-inline-start: 4px;
  border-block-end: 1px dashed #b9b7c2;
  color: #a8a6b0;
  inset-block-start: 0;
  inset-inline: 0;
}

.sketsa-foto {
  position: absolute;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 1px solid #2f2b3d;
  background: repeating-linear-gradient(45deg, #f4f3fe, #f4f3fe 6px, #ebe9fd 6px, #ebe9fd 12px);
  text-align: center;
  transition: all 0.15s ease;
}

.sketsa-foto-mati {
  opacity: 0.25;
}

.sketsa-mati {
  position: absolute;
  color: #a8a6b0;
  font-style: italic;
  inset-block-start: 40%;
  inset-inline-start: 4px;
}

.sketsa-ttd {
  position: absolute;
}

.sketsa-ttd-nama {
  font-weight: 600;
}
</style>
