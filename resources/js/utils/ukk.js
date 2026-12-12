/**
 * Mengonversi nilai angka UKK menjadi kesimpulan/predikat sesuai aturan semester.
 *
 * @param {number|string|null|undefined} nilai
 * @param {number|string|null|undefined} semesterId
 * @returns {string}
 */
export function getKesimpulanUkk(nilai, semesterId) {
  if (nilai === null || nilai === undefined || nilai === '') {
    return ''
  }

  const numericScore = Number(nilai)
  if (Number.isNaN(numericScore)) {
    return ''
  }

  const semester = Number(semesterId) || 0

  if (semester >= 20252) {
    return numericScore >= 80 ? 'Kompeten' : 'Belum Kompeten'
  }

  if (semester >= 20251) {
    if (numericScore < 61) {
      return 'Belum Kompeten'
    }
    if (numericScore < 75) {
      return 'Cukup Kompeten'
    }
    if (numericScore < 90) {
      return 'Kompeten'
    }

    return 'Sangat Kompeten'
  }

  return numericScore >= 70 ? 'Kompeten' : 'Belum Kompeten'
}
