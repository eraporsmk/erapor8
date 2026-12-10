<script setup>
// Pengaturan Umum → Pas Foto di Cover: ukuran & geser kotak pas foto di halaman Identitas Peserta Didik (cover rapor).
// Nilai dalam mm (setting foto_cover per sekolah); tata letak PDF dihitung FotoSiswa::tataCover() — sketsa di sini
// memakai hitungan yang sama (isi halaman A4 180 mm: kolom TTD 90 mm, "Plh." 12,6 mm, celah 3 mm).
const props = defineProps({
  batas: { type: Object, default: () => ({ lebar: [20, 45], tinggi: [25, 60], x: [-40, 12], y: [-8, 30] }) },
  bawaan: { type: Object, default: () => ({ lebar: 30, tinggi: 40, x: 0, y: 0 }) },
  contoh: { type: Object, default: null }, // { peserta_didik_id, nama, kelas } untuk pratinjau PDF
})
const cover = defineModel({ type: Object, required: true }) // { lebar, tinggi, x, y }
const tampil = defineModel('tampil', { type: Boolean, default: false }) // setting foto_rapor
const emit = defineEmits(['notif'])

const ISI = 180, TTD = 90, PLH = 12.6, CELAH = 3, JARAK_ATAS = 8, TINGGI_SKETSA = 100
const kunciRasio = ref(Math.abs(cover.value.tinggi * 3 - cover.value.lebar * 4) < 1)
const setengah = v => Math.round(v * 2) / 2
const jepit = (v, [min, max]) => Math.min(Math.max(v, min), max)

// Batas geser kiri bergantung lebar kotak (sama dengan FotoSiswa::batasCover)
const batasX = computed(() => [Math.max(props.batas.x[0], -Math.floor(ISI - TTD - PLH - CELAH - cover.value.lebar - 2)), props.batas.x[1]])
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
  left: pctX(ISI - TTD - PLH - CELAH + cover.value.x - cover.value.lebar),
  top: pctY(JARAK_ATAS + cover.value.y),
  width: pctX(cover.value.lebar),
  height: pctY(cover.value.tinggi),
}))
// Blok TTD kepala sekolah: 2 baris teks (±10 mm), ruang tanda tangan 22 mm, lalu nama
const gayaTtd = { left: pctX(ISI - TTD + 1.3), top: pctY(JARAK_ATAS + 1.3) }
const gayaNama = { left: pctX(ISI - TTD + 1.3), top: pctY(JARAK_ATAS + 1.3 + 10 + 22) }

// Simpan dulu (hanya setelan ini), lalu buka cover siswa contoh. Jendela dibuka lebih dulu agar tidak diblokir browser.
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
        foto_rapor: tampil.value ? 1 : 0,
        foto_cover: cover.value,
      },
    })
    cover.value = { ...res.foto_cover }
    const url = `/cetak/rapor-cover/${props.contoh.peserta_didik_id}/${$user.sekolah_id}/${$semester.semester_id}`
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
          <VSwitch v-model="tampil" label="Tampilkan foto siswa di cover" hide-details class="mb-1" />
          <p class="text-caption text-medium-emphasis mb-4">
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
            Pratinjau memakai cover {{ contoh.nama }} ({{ contoh.kelas }}).
          </p>
        </VCol>
        <VCol cols="12" md="6">
          <div class="text-caption text-medium-emphasis mb-1">Sketsa bagian bawah halaman Identitas Peserta Didik</div>
          <div class="sketsa-cover">
            <div class="sketsa-garis">… data peserta didik</div>
            <div class="sketsa-foto" :style="gayaFoto">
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

.sketsa-ttd {
  position: absolute;
}

.sketsa-ttd-nama {
  font-weight: 600;
}
</style>
