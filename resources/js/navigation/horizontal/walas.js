export default [
  {
    title: 'Wali Kelas',
    icon: { icon: 'tabler-copy' },
    children: [
      {
        // Kelengkapan rapor kelas sendiri + nama siswa / guru mapel yang belum mengisi
        title: 'Kesiapan Rapor',
        to: 'walas-kesiapan-rapor',
        icon: { icon: 'tabler-hand-finger-right' },
        action: 'read',
        subject: 'Wali',
      },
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
        // PDF transkrip Kelas X–XII siswa rombel wali kelas ini saja
        title: 'Transkrip Nilai',
        to: 'walas-transkrip-nilai',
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
  }
]
