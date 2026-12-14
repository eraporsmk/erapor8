import { denganTandaKesehatan } from '@/utils/tandaKesehatan'

// Tanda di menu Kesehatan & Log bila Cek Kesehatan menemukan masalah (lihat utils/tandaKesehatan.js)
export default [
  {
    title: 'Pengaturan',
    icon: 'wrench',
    children: [
      {
        title: 'Umum',
        to: 'pengaturan-umum',
        icon: 'gear',
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Tanda Tangan Wali Kelas',
        to: 'pengaturan-tanda-tangan-wali-kelas',
        icon: 'signature',
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Akses Pengguna',
        to: 'pengaturan-pengguna',
        icon: 'user-lock',
        action: 'read',
        subject: 'Administrator',
      },
      {
        title: 'Backup/Restore Database',
        to: 'pengaturan-backup-restore',
        icon: 'database',
        action: 'read',
        subject: 'Administrator',
      },
      denganTandaKesehatan({
        title: 'Kesehatan & Log',
        to: 'pengaturan-kesehatan-log',
        icon: 'heart-pulse',
        action: 'read',
        subject: 'Administrator',
      }),
    ],
  },
  {
    icon: 'laptop-code',
    to: 'changelog',
    title: 'Daftar Perubahan',
    subject: 'Administrator',
    action: 'read',
  },
  {
    icon: 'terminal',
    to: 'check-update',
    title: 'Cek Pembaharuan',
    subject: 'Administrator',
    action: 'read',
  },
]
