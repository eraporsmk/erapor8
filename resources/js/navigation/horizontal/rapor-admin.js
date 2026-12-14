// Menu Rapor khusus Admin (dipisah dari walas.js agar menu admin tersusun per bagian)
export default [
  {
    // Admin & Waka: kelengkapan rapor semua rombel dalam satu tabel (halaman sama dengan Monitoring → Kesiapan Rapor)
    title: 'Kesiapan Rapor',
    to: 'monitoring-kesiapan-rapor',
    icon: { icon: 'tabler-checklist' },
    action: 'read',
    subject: 'Administrator',
  },
  {
    // Admin & Waka: rata-rata, nilai di bawah batas tuntas, isian janggal (halaman sama dengan Monitoring → Analisis Nilai)
    title: 'Analisis Nilai',
    to: 'monitoring-analisis-nilai',
    icon: { icon: 'tabler-chart-bar' },
    action: 'read',
    subject: 'Administrator',
  },
  {
    // Admin saja: Cetak Rapor kelas mana pun (isi sama dengan Wali Kelas → Cetak Rapor, termasuk ZIP)
    title: 'Cetak Rapor Kelas',
    to: 'cetak-rapor-kelas',
    icon: { icon: 'tabler-printer' },
    action: 'read',
    subject: 'Administrator',
  },
  {
    // Admin saja: transkrip Kelas X–XII (siswa aktif & alumni)
    title: 'Transkrip Nilai',
    icon: { icon: 'tabler-certificate' },
    action: 'read',
    subject: 'Administrator',
    children: [
      {
        title: 'Semua Kelas',
        to: 'transkrip-nilai',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Kelas XII',
        to: 'transkrip-nilai-kelas-xii',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Administrator',
      },
    ],
  },
]
