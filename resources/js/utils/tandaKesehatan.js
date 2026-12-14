// Tanda (badge) di menu Pengaturan → Kesehatan & Log bila Cek Kesehatan menemukan masalah/perhatian (khusus Admin).
// Item menu membaca status ini lewat getter, jadi tanda berubah tanpa memuat ulang halaman.
import { reactive } from 'vue'
import { $api } from '@/utils/api'

const KUNCI = 'tandaKesehatan'
const UMUR_MS = 10 * 60 * 1000 // hasil disimpan 10 menit di sessionStorage, supaya tidak memeriksa di setiap halaman

export const tandaKesehatan = reactive({ masalah: 0, peringatan: 0 })

const jumlah = () => tandaKesehatan.masalah + tandaKesehatan.peringatan

/**
 * Tambahkan badge ke item menu sebagai GETTER (bukan nilai tetap), sehingga VerticalNavLink/VerticalNavGroup membaca
 * status terbaru setiap kali digambar. Jangan memakai spread ({...}) karena spread membekukan nilai getter.
 */
export const denganTandaKesehatan = item => Object.defineProperties(item, {
  badgeContent: { get: () => (jumlah() ? String(jumlah()) : undefined), enumerable: true },
  badgeClass: { get: () => (tandaKesehatan.masalah ? 'bg-error' : 'bg-warning'), enumerable: true },
})

/** Dipanggil halaman Cek Kesehatan setelah memeriksa, supaya tanda langsung sesuai. */
export const setelTandaKesehatan = ringkas => {
  tandaKesehatan.masalah = ringkas?.masalah || 0
  tandaKesehatan.peringatan = ringkas?.peringatan || 0
  try {
    sessionStorage.setItem(KUNCI, JSON.stringify({ waktu: Date.now(), masalah: tandaKesehatan.masalah, peringatan: tandaKesehatan.peringatan }))
  }
  catch {}
}

/** Dipanggil layout saat aplikasi dibuka (hanya untuk Admin). */
export const muatTandaKesehatan = async semesterId => {
  try {
    const simpan = JSON.parse(sessionStorage.getItem(KUNCI) || 'null')
    if (simpan && Date.now() - simpan.waktu < UMUR_MS) {
      tandaKesehatan.masalah = simpan.masalah
      tandaKesehatan.peringatan = simpan.peringatan
      return
    }
  }
  catch {}
  try {
    const res = await $api('/sistem/kesehatan', { query: { semester_id: semesterId } })
    setelTandaKesehatan(res.ringkas)
  }
  catch {
    // tanda menu hanya pelengkap: gagal memeriksa tidak perlu mengganggu
  }
}
