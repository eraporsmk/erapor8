<script setup>
// Tabel Cetak Rapor satu kelas + tombol "Unduh semua (ZIP)".
// Dipakai halaman Wali Kelas (walas/cetak-rapor) dan Admin (cetak-rapor-kelas) supaya isinya selalu sama.
import { buatZipPdf } from '@/utils/zipPdf'

const props = defineProps({
  siswa: { type: Array, default: () => [] },
  // { sekolah_id, semester_id, merdeka, rapor_pts, is_ppa, is_new_ppa }
  form: { type: Object, required: true },
  namaRombel: { type: String, default: '' },
})

// Kolom dokumen = satu sumber untuk tombol per siswa DAN tombol "Unduh semua (ZIP)".
const dokumen = computed(() => {
  const f = props.form
  const akademik = f.is_new_ppa
    ? item => `/cetak/rapor-akademik/${item.peserta_didik_id}/${f.sekolah_id}/${f.semester_id}`
    : (f.merdeka || f.is_ppa)
      ? item => `/cetak/rapor-nilai-akhir/${item.anggota_rombel.anggota_rombel_id}/${f.sekolah_id}/${f.semester_id}`
      : item => `/cetak/rapor-semester/${item.peserta_didik_id}/${f.sekolah_id}/${f.semester_id}`
  return [
    { kunci: 'depan', label: 'Halaman Depan', warna: 'success', url: item => `/cetak/rapor-cover/${item.peserta_didik_id}/${f.sekolah_id}/${f.semester_id}` },
    { kunci: 'akademik', label: 'Rapor Akademik', warna: 'warning', url: akademik },
    f.rapor_pts && { kunci: 'pts', label: 'Rapor Tengah Semester', warna: 'primary', url: item => `/cetak/rapor-tengah-semester/${item.peserta_didik_id}/${f.semester_id}` },
    f.merdeka && !f.is_new_ppa && { kunci: 'p5', label: 'Rapor P5', warna: 'info', url: item => `/cetak/rapor-p5/${item.anggota_rombel.anggota_rombel_id}/${f.semester_id}` },
    { kunci: 'pendukung', label: 'Dokumen Pendukung', warna: 'error', url: item => `/cetak/rapor-pelengkap/${item.peserta_didik_id}/${f.sekolah_id}/${f.semester_id}` },
  ].filter(Boolean)
})

// ── Unduh semua siswa jadi satu ZIP (PDF tetap satu berkas per siswa) ──
// PDF diambil satu per satu dari alamat cetak yang sama dengan tombol per siswa, lalu dirakit di browser:
// server tidak perlu membuat satu kelas sekaligus (batas waktu PHP 60 dtk).
const zip = ref({ jalan: false, label: '', selesai: 0, total: 0, sekarang: '', gagal: [] })
const hasilZip = ref({ tampil: false, pesan: '', gagal: [] })
const bersihkanNama = teks => String(teks || '').replace(/[\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim()

const unduhZip = async doc => {
  const siswa = props.siswa
  if (!siswa.length || zip.value.jalan) return
  zip.value = { jalan: true, label: doc.label, selesai: 0, total: siswa.length, sekarang: '', gagal: [] }
  const berkas = new Array(siswa.length)
  let antre = 0

  // 3 PDF sekaligus: cukup cepat tanpa membebani server.
  const pekerja = async () => {
    while (antre < siswa.length) {
      const i = antre++
      const item = siswa[i]
      zip.value.sekarang = item.nama
      try {
        const res = await fetch(doc.url(item), { credentials: 'same-origin' })
        const jenis = res.headers.get('content-type') || ''
        if (!res.ok || !jenis.includes('pdf')) throw new Error(`HTTP ${res.status}`)
        berkas[i] = {
          nama: `${String(i + 1).padStart(2, '0')}. ${bersihkanNama(item.nama)} - ${doc.label}.pdf`,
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
    tautan.download = `${doc.label} - ${bersihkanNama(props.namaRombel) || 'Kelas'}.zip`
    document.body.appendChild(tautan)
    tautan.click()
    tautan.remove()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 60000)
  }
  hasilZip.value = {
    tampil: true,
    pesan: ada.length
      ? `${ada.length} PDF ${doc.label} berhasil dimasukkan ke ZIP.`
      : `Tidak ada PDF ${doc.label} yang berhasil dibuat.`,
    gagal: [...zip.value.gagal],
  }
  zip.value.jalan = false
}
</script>
<template>
  <template v-if="siswa.length">
    <VCardText class="pt-0">
      <div class="text-body-2 mb-2">
        Unduh semua siswa sekaligus — satu berkas ZIP berisi PDF terpisah tiap siswa:
      </div>
      <div class="d-flex flex-wrap gap-2">
        <VBtn v-for="doc in dokumen" :key="doc.kunci" :color="doc.warna" variant="tonal" prepend-icon="tabler-file-zip"
          :disabled="zip.jalan" :loading="zip.jalan && zip.label === doc.label" @click="unduhZip(doc)">
          {{ doc.label }} (ZIP)
        </VBtn>
      </div>
      <div v-if="zip.jalan" class="mt-3">
        <VProgressLinear :model-value="zip.total ? (zip.selesai / zip.total) * 100 : 0" color="primary" height="8" rounded />
        <div class="text-caption mt-1">
          Menyiapkan {{ zip.label }}: {{ zip.selesai }} / {{ zip.total }} — {{ zip.sekarang }}. Jangan tutup halaman ini.
        </div>
      </div>
    </VCardText>
    <VTable class="text-no-wrap">
      <thead>
        <tr>
          <th class="text-center">Peserta Didik</th>
          <th class="text-center" v-for="doc in dokumen" :key="doc.kunci">{{ doc.label }}</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in siswa" :key="item.peserta_didik_id">
          <td>
            <ProfileSiswa :item="item" />
          </td>
          <td class="text-center" v-for="doc in dokumen" :key="doc.kunci">
            <VBtn size="x-large" icon="tabler-file-type-pdf" :color="doc.warna" variant="text" :href="doc.url(item)"
              target="_blank" />
          </td>
        </tr>
      </tbody>
    </VTable>
  </template>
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
</template>
