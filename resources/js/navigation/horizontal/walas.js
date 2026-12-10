export default [
  {
    title: 'Wali Kelas',
    icon: { icon: 'tabler-copy' },
    children: [
      {
        title: 'Catatan Sikap',
        to: 'walas-catatan-sikap',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Praktik Kerja Lapangan',
        to: 'walas-pkl',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Ketidakhadiran',
        to: 'walas-ketidakhadiran',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Nilai Ekstrakurikuler',
        to: 'walas-nilai-ekstrakurikuler',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Kokurikuler',
        to: 'walas-kokurikuler',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Catatan Wali Kelas',
        to: 'walas-catatan-walas',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Kenaikan Kelas',
        to: 'walas-kenaikan-kelas',
        icon: { icon: 'tabler-hand-finger-right' },
        subject: 'Kenaikan',
        action: 'read',
      },
      {
        title: 'Cetak Rapor',
        to: 'walas-cetak-rapor',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Unduh Leger',
        to: 'walas-unduh-legger',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
      {
        title: 'Tanda Tangan',
        to: 'walas-tanda-tangan',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
    ],
  },
  {
    title: 'Wali Kelas (Matpil)',
    icon: { icon: 'tabler-copy' },
    children: [
      {
        title: 'Unduh Leger',
        to: 'walas-unduh-legger-matpil',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Pilihan',
      },
    ]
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
