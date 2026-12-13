// Penyusun ZIP mode "store" (tanpa kompresi) — dipakai unduh rapor satu kelas (walas/cetak-rapor).
// PDF sudah terkompresi, jadi store praktis sama kecilnya; tanpa dependensi (pnpm 9 menulis ulang lockfile v6).

const TABEL_CRC = (() => {
  const t = new Uint32Array(256)
  for (let n = 0; n < 256; n++) {
    let c = n
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1
    t[n] = c >>> 0
  }
  return t
})()

const crc32 = isi => {
  let c = 0xFFFFFFFF
  for (let i = 0; i < isi.length; i++) c = TABEL_CRC[(c ^ isi[i]) & 0xFF] ^ (c >>> 8)
  return (c ^ 0xFFFFFFFF) >>> 0
}

/**
 * @param {{ nama: string, isi: Uint8Array }[]} berkas nama boleh berhuruf non-ASCII (ditandai UTF-8)
 * @returns {Blob} application/zip
 */
export function buatZipPdf(berkas) {
  const enc = new TextEncoder()
  const sekarang = new Date()
  const waktu = (sekarang.getHours() << 11) | (sekarang.getMinutes() << 5) | (sekarang.getSeconds() >> 1)
  const tanggal = ((sekarang.getFullYear() - 1980) << 9) | ((sekarang.getMonth() + 1) << 5) | sekarang.getDate()
  const isiZip = []
  const pusat = []
  let offset = 0

  for (const { nama, isi } of berkas) {
    const namaB = enc.encode(nama)
    const crc = crc32(isi)

    const lokal = new DataView(new ArrayBuffer(30))
    lokal.setUint32(0, 0x04034B50, true)
    lokal.setUint16(4, 20, true)
    lokal.setUint16(6, 0x0800, true) // nama UTF-8
    lokal.setUint16(10, waktu, true)
    lokal.setUint16(12, tanggal, true)
    lokal.setUint32(14, crc, true)
    lokal.setUint32(18, isi.length, true)
    lokal.setUint32(22, isi.length, true)
    lokal.setUint16(26, namaB.length, true)
    isiZip.push(lokal, namaB, isi)

    const p = new DataView(new ArrayBuffer(46))
    p.setUint32(0, 0x02014B50, true)
    p.setUint16(4, 20, true)
    p.setUint16(6, 20, true)
    p.setUint16(8, 0x0800, true)
    p.setUint16(12, waktu, true)
    p.setUint16(14, tanggal, true)
    p.setUint32(16, crc, true)
    p.setUint32(20, isi.length, true)
    p.setUint32(24, isi.length, true)
    p.setUint16(28, namaB.length, true)
    p.setUint32(42, offset, true)
    pusat.push(p, namaB)

    offset += 30 + namaB.length + isi.length
  }

  const ukuranPusat = pusat.reduce((n, b) => n + b.byteLength, 0)
  const akhir = new DataView(new ArrayBuffer(22))
  akhir.setUint32(0, 0x06054B50, true)
  akhir.setUint16(8, berkas.length, true)
  akhir.setUint16(10, berkas.length, true)
  akhir.setUint32(12, ukuranPusat, true)
  akhir.setUint32(16, offset, true)

  return new Blob([...isiZip, ...pusat, akhir], { type: 'application/zip' })
}
