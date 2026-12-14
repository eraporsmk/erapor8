<script setup>
/**
 * Wali Kelas → Kesiapan Rapor: kelengkapan rapor kelas sendiri, beserta NAMA siswa yang belum lengkap dan guru mapel
 * yang belum mengisi. Hitungan sama dengan Rapor → Kesiapan Rapor (admin/waka). Backend: KesiapanRaporController::walas.
 */
definePage({
  meta: {
    action: 'read',
    subject: 'Wali',
    title: 'Kesiapan Rapor Kelas',
  },
})

const memuat = ref(true)
const data = ref(null)
const galat = ref('')
const snackbar = ref({ tampil: false, warna: 'success', teks: '' })

const muat = async () => {
  memuat.value = true
  galat.value = ''
  try {
    data.value = await $api('/kesiapan-rapor/walas', { query: { semester_id: $semester.semester_id } })
  } catch (error) {
    galat.value = error?.response?._data?.message || 'Data kesiapan rapor gagal dimuat.'
  } finally {
    memuat.value = false
  }
}
onMounted(muat)

const gayaStatus = {
  siap: { warna: 'success', teks: 'Siap cetak', ikon: 'tabler-circle-check' },
  kurang: { warna: 'warning', teks: 'Belum lengkap', ikon: 'tabler-alert-triangle' },
  kosong: { warna: 'secondary', teks: 'Tanpa siswa', ikon: 'tabler-users-minus' },
}
const warnaSel = (isi, dari) => (dari === 0 ? 'secondary' : isi >= dari ? 'success' : isi > 0 ? 'warning' : 'error')

// Bagian yang diisi wali kelas, dengan tautan ke halaman pengisiannya.
const bagian = r => [
  { kunci: 'catatan', judul: 'Catatan Wali Kelas', ke: 'walas-catatan-walas', ikon: 'tabler-notes' },
  { kunci: 'absensi', judul: 'Ketidakhadiran', ke: 'walas-ketidakhadiran', ikon: 'tabler-calendar-x' },
  { kunci: 'ekskul', judul: 'Nilai Ekskul', ke: null, ikon: 'tabler-ball-football', catatan: 'diisi pembina ekskul' },
  { kunci: 'kenaikan', judul: 'Kenaikan Kelas', ke: 'walas-kenaikan-kelas', ikon: 'tabler-stairs-up' },
  { kunci: 'kokurikuler', judul: 'Kokurikuler', ke: 'walas-kokurikuler', ikon: 'tabler-puzzle', info: true },
].filter(b => r[b.kunci] !== null)

const mapelBelum = r => r.mapel.filter(m => m.dinilai < m.target)
const tampilSemuaMapel = ref(false)

// Teks siap tempel (mis. ke grup guru) berisi mapel yang belum lengkap beserta nama siswanya.
const salinMapel = async r => {
  const baris = mapelBelum(r).map(m => {
    const nama = (r.rincian.mapel[m.pembelajaran_id] || []).map(s => s.nama)
    return `- ${m.nama} (${m.guru}): ${m.target - m.dinilai} siswa belum dinilai${nama.length <= 10 ? `: ${nama.join(', ')}` : ''}`
  })
  const teks = `Kelas ${r.nama} — nilai rapor yang belum lengkap (${data.value.semester}):\n${baris.join('\n')}`
  try {
    await navigator.clipboard.writeText(teks)
    snackbar.value = { tampil: true, warna: 'success', teks: 'Daftar disalin. Tempel ke pesan untuk guru.' }
  } catch {
    snackbar.value = { tampil: true, warna: 'error', teks: 'Tidak bisa menyalin otomatis.' }
  }
}
</script>

<template>
  <section>
    <VCard v-if="memuat && !data">
      <VCardText class="text-center py-10">
        <VProgressCircular :size="60" indeterminate color="primary" />
      </VCardText>
    </VCard>
    <VCard v-else-if="galat">
      <VCardText>
        <VAlert type="error" variant="tonal">{{ galat }}</VAlert>
      </VCardText>
    </VCard>
    <VCard v-else-if="data && !data.rombel.length">
      <VCardText>
        <VAlert type="info" variant="tonal">Anda bukan wali kelas rombel reguler di semester {{ data.semester }}.</VAlert>
      </VCardText>
    </VCard>

    <VCard v-for="r in data?.rombel || []" :key="r.rombongan_belajar_id" class="mb-6">
      <VCardItem class="pb-4">
        <VCardTitle class="d-flex align-center flex-wrap gap-3">
          Kesiapan Rapor Kelas {{ r.nama }}
          <VChip :color="gayaStatus[r.status].warna" :prepend-icon="gayaStatus[r.status].ikon" label>
            {{ gayaStatus[r.status].teks }}
          </VChip>
        </VCardTitle>
        <VCardSubtitle class="text-wrap">
          {{ data.semester }} · {{ r.siswa }} siswa. Halaman ini hanya membaca; isi kekurangannya lewat menu terkait.
        </VCardSubtitle>
        <template #append>
          <VBtn variant="tonal" prepend-icon="tabler-refresh" :loading="memuat" @click="muat">Muat Ulang</VBtn>
        </template>
      </VCardItem>
      <VDivider />

      <VCardText v-if="r.status === 'siap'">
        <VAlert type="success" variant="tonal">Semua isian rapor kelas ini sudah lengkap. Rapor siap dicetak.</VAlert>
      </VCardText>

      <!-- Bagian yang diisi wali kelas -->
      <VCardText>
        <VRow>
          <VCol v-for="b in bagian(r)" :key="b.kunci" cols="12" sm="6" md="4" lg>
            <div class="kotak pa-4 rounded h-100 d-flex flex-column">
              <div class="d-flex align-center gap-2 mb-2">
                <VIcon :icon="b.ikon" size="20" />
                <span class="text-body-1 font-weight-medium">{{ b.judul }}</span>
                <VChip v-if="b.info" size="x-small" label>info</VChip>
              </div>
              <VChip size="small" label class="align-self-start" :variant="b.info ? 'outlined' : 'tonal'"
                :color="b.info ? 'secondary' : warnaSel(r[b.kunci].isi, r[b.kunci].dari)">
                {{ r[b.kunci].dari === 0 ? 'tidak ada' : `${r[b.kunci].isi} dari ${r[b.kunci].dari}` }}
              </VChip>
              <div v-if="r.rincian[b.kunci]?.length" class="mt-3">
                <div class="text-caption text-medium-emphasis mb-1">
                  Belum{{ b.kunci === 'ekskul' ? ` dinilai (${b.catatan})` : '' }}:
                </div>
                <div class="d-flex flex-wrap gap-1 daftar-nama">
                  <VChip v-for="(s, i) in r.rincian[b.kunci]" :key="i" size="x-small" variant="tonal"
                    :color="b.info ? 'secondary' : 'warning'">
                    {{ s.nama }}{{ s.ekskul ? ` · ${s.ekskul}` : '' }}
                  </VChip>
                </div>
              </div>
              <VSpacer />
              <VBtn v-if="b.ke && r.rincian[b.kunci]?.length" size="small" variant="text" class="align-self-start mt-2 px-0"
                append-icon="tabler-arrow-right" :to="{ name: b.ke }">
                Isi sekarang
              </VBtn>
            </div>
          </VCol>
        </VRow>
      </VCardText>
      <VDivider />

      <!-- Nilai mapel -->
      <VCardItem class="pb-2">
        <VCardTitle class="text-h6 d-flex align-center flex-wrap gap-3">
          Nilai Mata Pelajaran
          <VChip size="small" label :color="warnaSel(r.mapel_lengkap, r.mapel_total)">
            {{ r.mapel_lengkap }} dari {{ r.mapel_total }} mapel lengkap
          </VChip>
        </VCardTitle>
        <template #append>
          <div class="d-flex gap-2 flex-wrap">
            <VBtn v-if="mapelBelum(r).length" size="small" variant="tonal" prepend-icon="tabler-copy" @click="salinMapel(r)">
              Salin daftar untuk guru
            </VBtn>
            <VBtn size="small" variant="text" @click="tampilSemuaMapel = !tampilSemuaMapel">
              {{ tampilSemuaMapel ? 'Hanya yang belum lengkap' : 'Tampilkan semua mapel' }}
            </VBtn>
          </div>
        </template>
      </VCardItem>
      <VTable density="comfortable">
        <thead>
          <tr>
            <th>Mata Pelajaran</th>
            <th>Guru</th>
            <th class="text-center">Dinilai</th>
            <th>Siswa belum dinilai</th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="!(tampilSemuaMapel ? r.mapel : mapelBelum(r)).length">
            <td colspan="4" class="text-success py-4">Semua mapel sudah dinilai lengkap.</td>
          </tr>
          <tr v-for="m in (tampilSemuaMapel ? r.mapel : mapelBelum(r))" :key="m.pembelajaran_id">
            <td>{{ m.nama }}</td>
            <td>{{ m.guru }}</td>
            <td class="text-center">
              <VChip size="small" label :color="warnaSel(m.dinilai, m.target)">{{ m.dinilai }}/{{ m.target }}</VChip>
            </td>
            <td class="py-2">
              <div v-if="r.rincian.mapel[m.pembelajaran_id]?.length" class="d-flex flex-wrap gap-1">
                <VChip v-for="(s, i) in r.rincian.mapel[m.pembelajaran_id]" :key="i" size="x-small" variant="tonal" color="warning">
                  {{ s.nama }}
                </VChip>
              </div>
              <span v-else class="text-success">-</span>
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
    <VSnackbar v-model="snackbar.tampil" :color="snackbar.warna" location="top end">{{ snackbar.teks }}</VSnackbar>
  </section>
</template>

<style scoped>
.kotak {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.daftar-nama {
  max-block-size: 160px;
  overflow-y: auto;
}
</style>
