<script setup>
/**
 * Unggah & atur tanda tangan wali kelas untuk rapor (backend: TtdGuruController, TandaTanganGuru).
 * Dipakai di /walas/tanda-tangan (guru sendiri, guruId kosong) dan dialog Admin /pengaturan/tanda-tangan-wali-kelas.
 *
 * Pratinjau di layar memakai skala mm → px yang sama dengan rumus cetak: area 20 mm, gambar di tengah area lalu
 * digeser. Hasil pasti dicek lewat tombol "Pratinjau PDF" (dirender mPDF persis seperti rapor).
 */
const props = defineProps({
  guruId: { type: String, default: null },
})
const emit = defineEmits(['berubah'])

const SKALA = 4 // px per mm di pratinjau layar
const aturan = ref({ area: 20, tinggi_bawaan: 18, tinggi_min: 8, tinggi_maks: 35, geser_x_maks: 40, geser_y_maks: 20 })
const guru = ref({ nama: '', nip: '' })
const ttd = ref(null) // data tersimpan
const posisi = ref({ tinggi: 18, geser_x: 0, geser_y: 0 }) // isian (belum tentu tersimpan)
const berkas = ref(null)
const loading = ref({ muat: true, unggah: false, simpan: false, hapus: false, pdf: false })
const dialogHapus = ref(false)
const isAlertDialogVisible = ref(false)
const notif = ref({ color: '', title: '', text: '' })

const query = () => (props.guruId ? { guru_id: props.guruId } : {})
const tampilkan = data => {
  notif.value = data
  isAlertDialogVisible.value = true
}
const pesanGagal = data => ({
  color: 'error',
  title: 'Gagal!',
  text: data?.text || Object.values(data?.errors || {})[0]?.[0] || data?.message || 'Terjadi kesalahan. Coba lagi.',
})
const pakaiData = data => {
  ttd.value = data
  if (data) posisi.value = { tinggi: data.tinggi, geser_x: data.geser_x, geser_y: data.geser_y }
}

const muat = async () => {
  loading.value.muat = true
  try {
    const data = await $api('/ttd-guru', { query: query() })
    aturan.value = data.aturan
    guru.value = data.guru
    pakaiData(data.ttd)
  } catch (error) {
    tampilkan(pesanGagal(error?.data))
  } finally {
    loading.value.muat = false
  }
}
onMounted(muat)
watch(() => props.guruId, muat)

const unggah = async () => {
  const file = Array.isArray(berkas.value) ? berkas.value[0] : berkas.value
  if (!file) return
  loading.value.unggah = true
  const body = new FormData()
  body.append('berkas', file)
  if (props.guruId) body.append('guru_id', props.guruId)
  try {
    const data = await $api('/ttd-guru/unggah', { method: 'POST', body })
    pakaiData(data.ttd)
    berkas.value = null
    emit('berubah', data.ttd)
    tampilkan(data)
  } catch (error) {
    tampilkan(pesanGagal(error?.data))
  } finally {
    loading.value.unggah = false
  }
}
watch(berkas, val => {
  if (val && (!Array.isArray(val) || val.length)) unggah()
})

const berubah = computed(() => ttd.value && (
  posisi.value.tinggi !== ttd.value.tinggi || posisi.value.geser_x !== ttd.value.geser_x || posisi.value.geser_y !== ttd.value.geser_y
))
const simpan = async () => {
  loading.value.simpan = true
  try {
    const data = await $api('/ttd-guru/setelan', { method: 'POST', body: { ...query(), ...posisi.value } })
    pakaiData(data.ttd)
    emit('berubah', data.ttd)
    tampilkan(data)
  } catch (error) {
    tampilkan(pesanGagal(error?.data))
  } finally {
    loading.value.simpan = false
  }
}
const bawaan = () => {
  posisi.value = { tinggi: aturan.value.tinggi_bawaan, geser_x: 0, geser_y: 0 }
}
const hapus = async () => {
  dialogHapus.value = false
  loading.value.hapus = true
  try {
    const data = await $api('/ttd-guru/hapus', { method: 'POST', body: query() })
    pakaiData(null)
    emit('berubah', null)
    tampilkan(data)
  } catch (error) {
    tampilkan(pesanGagal(error?.data))
  } finally {
    loading.value.hapus = false
  }
}
const pratinjauPdf = async () => {
  if (berubah.value) await simpan()
  loading.value.pdf = true
  try {
    const blob = await $api('/ttd-guru/pratinjau', { query: query(), responseType: 'blob' })
    window.open(URL.createObjectURL(blob), '_blank')
  } catch (error) {
    tampilkan(pesanGagal(null))
  } finally {
    loading.value.pdf = false
  }
}

// Pratinjau layar: rumus sama dengan TandaTanganGuru::cetakDari (atas = (area - tinggi)/2 + geser_y).
const gayaGambar = computed(() => ({
  left: `${posisi.value.geser_x * SKALA}px`,
  top: `${((aturan.value.area - posisi.value.tinggi) / 2 + posisi.value.geser_y) * SKALA}px`,
  height: `${posisi.value.tinggi * SKALA}px`,
}))

// Geser dengan menyeret gambar (mouse / sentuh).
let seret = null
const batas = (nilai, maks) => Math.max(-maks, Math.min(maks, Math.round(nilai * 2) / 2))
const mulaiSeret = e => {
  seret = { x: e.clientX, y: e.clientY, gx: posisi.value.geser_x, gy: posisi.value.geser_y }
  e.target.setPointerCapture?.(e.pointerId)
}
const gerakSeret = e => {
  if (!seret) return
  posisi.value.geser_x = batas(seret.gx + (e.clientX - seret.x) / SKALA, aturan.value.geser_x_maks)
  posisi.value.geser_y = batas(seret.gy + (e.clientY - seret.y) / SKALA, aturan.value.geser_y_maks)
}
const selesaiSeret = () => {
  seret = null
}
</script>

<template>
  <div v-if="loading.muat" class="text-center py-10">
    <VProgressCircular indeterminate color="primary" />
  </div>
  <VRow v-else>
    <VCol cols="12" md="6">
      <p class="text-body-2 mb-1 text-medium-emphasis">Pratinjau bagian bawah rapor</p>
      <div class="ttd-kertas">
        <div class="ttd-blok" :style="{ fontSize: `${3.4 * SKALA}px` }">
          <div>Kota, tanggal rapor<br>Wali Kelas</div>
          <div class="ttd-area" :style="{ height: `${aturan.area * SKALA}px` }">
            <img v-if="ttd" :src="ttd.url" class="ttd-gambar" :style="gayaGambar" alt="Tanda tangan" draggable="false"
              @pointerdown.prevent="mulaiSeret" @pointermove="gerakSeret" @pointerup="selesaiSeret"
              @pointercancel="selesaiSeret">
            <div v-else class="ttd-kosong">Belum ada tanda tangan<br>(ruang tanda tangan basah)</div>
          </div>
          <div><strong><u>{{ guru.nama }}</u></strong><br>NIP. {{ guru.nip }}</div>
        </div>
      </div>
      <p v-if="ttd" class="text-caption text-medium-emphasis mt-1 mb-0">
        Seret tanda tangan untuk menggeser, atau pakai pengatur di samping. Ukuran & posisi berlaku untuk semua cetak rapor.
      </p>
    </VCol>
    <VCol cols="12" md="6">
      <VFileInput v-model="berkas" accept="image/*" :loading="loading.unggah" :disabled="loading.unggah"
        :label="ttd ? 'Ganti tanda tangan (foto/scan)' : 'Unggah tanda tangan (foto/scan)'" prepend-icon="tabler-signature" />
      <p class="text-caption text-medium-emphasis mt-1">
        Tanda tangan dengan tinta hitam/biru di kertas putih polos, lalu foto/scan. Latar dihapus & dipotong rapat
        otomatis, ukuran awal langsung pas.
      </p>
      <template v-if="ttd">
        <div class="mt-4">
          <div class="d-flex justify-space-between text-body-2"><span>Ukuran (tinggi)</span><span>{{ posisi.tinggi }} mm</span></div>
          <VSlider v-model="posisi.tinggi" :min="aturan.tinggi_min" :max="aturan.tinggi_maks" :step="0.5" hide-details color="primary" />
        </div>
        <div class="mt-2">
          <div class="d-flex justify-space-between text-body-2">
            <span>Geser kiri ⟷ kanan</span><span>{{ posisi.geser_x > 0 ? '+' : '' }}{{ posisi.geser_x }} mm</span>
          </div>
          <VSlider v-model="posisi.geser_x" :min="-aturan.geser_x_maks" :max="aturan.geser_x_maks" :step="0.5" hide-details color="primary" />
        </div>
        <div class="mt-2">
          <div class="d-flex justify-space-between text-body-2">
            <span>Geser atas ⟷ bawah</span><span>{{ posisi.geser_y > 0 ? '+' : '' }}{{ posisi.geser_y }} mm</span>
          </div>
          <VSlider v-model="posisi.geser_y" :min="-aturan.geser_y_maks" :max="aturan.geser_y_maks" :step="0.5" hide-details color="primary" />
        </div>
        <div class="d-flex flex-wrap gap-2 mt-4">
          <VBtn color="primary" :disabled="!berubah" :loading="loading.simpan" prepend-icon="tabler-device-floppy" @click="simpan">
            Simpan
          </VBtn>
          <VBtn color="secondary" variant="tonal" prepend-icon="tabler-restore" @click="bawaan">Ukuran Bawaan</VBtn>
          <VBtn color="info" variant="tonal" :loading="loading.pdf" prepend-icon="tabler-file-type-pdf" @click="pratinjauPdf">
            Pratinjau PDF
          </VBtn>
          <VBtn color="error" variant="text" :loading="loading.hapus" prepend-icon="tabler-trash" @click="dialogHapus = true">
            Hapus
          </VBtn>
        </div>
      </template>
    </VCol>
  </VRow>
  <VDialog v-model="dialogHapus" max-width="420">
    <VCard title="Hapus tanda tangan?">
      <VCardText>Rapor kembali memakai ruang kosong untuk tanda tangan basah.</VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" @click="dialogHapus = false">Batal</VBtn>
        <VBtn color="error" @click="hapus">Hapus</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
  <AlertDialog v-model:isDialogVisible="isAlertDialogVisible" :confirm-color="notif.color" :confirm-title="notif.title"
    :confirm-msg="notif.text" />
</template>

<style scoped>
.ttd-kertas {
  display: flex;
  justify-content: center;
  padding: 16px 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
  background: #fff;
  color: #222;
  overflow: hidden;
}

.ttd-blok {
  min-width: 60%;
  font-family: Tahoma, sans-serif;
  line-height: 1.25;
}

.ttd-area {
  position: relative;
  margin: 6px 0;
}

.ttd-gambar {
  position: absolute;
  max-width: none;
  cursor: grab;
  touch-action: none;
  user-select: none;
}

.ttd-gambar:active {
  cursor: grabbing;
}

.ttd-kosong {
  display: flex;
  align-items: center;
  height: 100%;
  font-size: 11px;
  color: #999;
  font-style: italic;
}
</style>
