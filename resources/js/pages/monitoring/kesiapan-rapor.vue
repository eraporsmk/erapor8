<script setup>
// Admin (menu Rapor) & Waka Kurikulum (menu Monitoring). Hak akses diperiksa server (403 untuk selain itu),
// karena meta router hanya bisa satu subject.
definePage({
  meta: {
    action: 'read',
    subject: 'Web',
    title: 'Kesiapan Rapor',
  },
})

const memuat = ref(true)
const data = ref(null)
const galat = ref('')
const terbuka = ref([])
const filterStatus = ref('semua')
const filterTingkat = ref(null)
const cari = ref('')
const snackbar = ref({ tampil: false, warna: 'success', teks: '' })

const muat = async () => {
  memuat.value = true
  galat.value = ''
  try {
    data.value = await $api('/kesiapan-rapor', { query: { semester_id: $semester.semester_id } })
  } catch (error) {
    galat.value = error?.response?._data?.message || 'Data kesiapan rapor gagal dimuat.'
  } finally {
    memuat.value = false
  }
}
onMounted(muat)

const pilihanStatus = [
  { title: 'Semua rombel', value: 'semua' },
  { title: 'Belum lengkap', value: 'kurang' },
  { title: 'Siap cetak', value: 'siap' },
]
const pilihanTingkat = computed(() => [...new Set((data.value?.rombel || []).map(r => r.tingkat))].sort().map(t => ({ title: `Kelas ${t}`, value: t })))

const gayaStatus = {
  siap: { warna: 'success', teks: 'Siap cetak', ikon: 'tabler-circle-check' },
  kurang: { warna: 'warning', teks: 'Belum lengkap', ikon: 'tabler-alert-triangle' },
  kosong: { warna: 'secondary', teks: 'Tanpa siswa', ikon: 'tabler-users-minus' },
}

const headers = computed(() => {
  const h = [
    { title: 'Rombel / Wali Kelas', key: 'nama' },
    { title: 'Siswa', key: 'siswa', align: 'center' },
    { title: 'Nilai Mapel', key: 'mapel', align: 'center', sortable: false },
    { title: 'Catatan', key: 'catatan', align: 'center', sortable: false },
    { title: 'Absensi', key: 'absensi', align: 'center', sortable: false },
    { title: 'Ekskul', key: 'ekskul', align: 'center', sortable: false },
  ]
  if (data.value?.pakai_kokurikuler)
    h.push({ title: 'Kokurikuler (info)', key: 'kokurikuler', align: 'center', sortable: false })
  if (data.value?.genap)
    h.push({ title: 'Kenaikan', key: 'kenaikan', align: 'center', sortable: false })
  h.push({ title: 'Status', key: 'status', align: 'center' })
  h.push({ title: '', key: 'data-table-expand', sortable: false })
  return h
})

const daftar = computed(() => {
  const q = cari.value.trim().toLowerCase()
  return (data.value?.rombel || []).filter(r =>
    (filterStatus.value === 'semua' || r.status === filterStatus.value)
    && (!filterTingkat.value || r.tingkat === filterTingkat.value)
    && (!q || r.nama.toLowerCase().includes(q) || r.wali_kelas.toLowerCase().includes(q)))
})

// Warna sel isi/dari: hijau lengkap, oranye sebagian, merah belum sama sekali.
const warnaSel = (isi, dari) => (dari === 0 ? 'secondary' : isi >= dari ? 'success' : isi > 0 ? 'warning' : 'error')
const mapelBelum = r => r.mapel.filter(m => m.dinilai < m.target)

const tampilSemuaMapel = ref({})
const mengunduh = ref(false)
const unduh = async () => {
  mengunduh.value = true
  try {
    const res = await $api.raw('/kesiapan-rapor/unduh', {
      query: { semester_id: $semester.semester_id },
      responseType: 'blob',
    })
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(res._data)
    tautan.download = `kesiapan-rapor-${data.value?.semester_id || ''}.xlsx`
    tautan.click()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 10000)
  } catch {
    snackbar.value = { tampil: true, warna: 'error', teks: 'Excel gagal diunduh.' }
  } finally {
    mengunduh.value = false
  }
}
</script>

<template>
  <section>
    <VCard>
      <VCardItem class="pb-4">
        <VCardTitle>Kesiapan Rapor</VCardTitle>
        <VCardSubtitle class="text-wrap">
          Kelengkapan rapor semua rombel{{ data ? ` — ${data.semester}` : '' }}: nilai mapel, catatan wali kelas,
          ketidakhadiran, dan ekskul. Klik baris untuk melihat mapel dan guru yang belum mengisi. Halaman ini hanya
          membaca data.
        </VCardSubtitle>
        <template #append>
          <div class="d-flex gap-2 flex-wrap">
            <VBtn variant="tonal" prepend-icon="tabler-refresh" :loading="memuat" @click="muat">Muat Ulang</VBtn>
            <VBtn color="success" prepend-icon="tabler-file-spreadsheet" :loading="mengunduh" :disabled="!data"
              @click="unduh">
              Unduh Excel
            </VBtn>
          </div>
        </template>
      </VCardItem>

      <VCardText v-if="galat">
        <VAlert color="error" variant="tonal" icon="tabler-lock">{{ galat }}</VAlert>
      </VCardText>

      <template v-else-if="data">
        <VCardText class="d-flex gap-2 flex-wrap pt-0">
          <VChip color="success" label prepend-icon="tabler-circle-check">{{ data.ringkasan.siap }} siap cetak</VChip>
          <VChip color="warning" label prepend-icon="tabler-alert-triangle">{{ data.ringkasan.kurang }} belum lengkap</VChip>
          <VChip v-if="data.ringkasan.mapel_belum" color="error" label prepend-icon="tabler-book">
            {{ data.ringkasan.mapel_belum }} mapel belum lengkap dinilai
          </VChip>
          <VChip v-if="data.ringkasan.kosong" color="secondary" label>{{ data.ringkasan.kosong }} rombel tanpa siswa</VChip>
        </VCardText>
        <VCardText class="pt-0">
          <VRow>
            <VCol cols="12" md="4">
              <AppSelect v-model="filterStatus" :items="pilihanStatus" label="Tampilkan" />
            </VCol>
            <VCol cols="12" md="3">
              <AppSelect v-model="filterTingkat" :items="pilihanTingkat" label="Tingkat" placeholder="Semua tingkat"
                clearable />
            </VCol>
            <VCol cols="12" md="5">
              <AppTextField v-model="cari" label="Cari rombel / wali kelas" prepend-inner-icon="tabler-search"
                clearable />
            </VCol>
          </VRow>
        </VCardText>
        <VDivider />

        <VDataTable v-model:expanded="terbuka" :headers="headers" :items="daftar" item-value="rombongan_belajar_id"
          :items-per-page="-1" show-expand expand-on-click density="comfortable" class="text-no-wrap kesiapan"
          :loading="memuat" no-data-text="Tidak ada rombel yang cocok.">
          <template #item.nama="{ item }">
            <div class="d-flex align-center gap-1">
              <span class="font-weight-medium text-high-emphasis">{{ item.nama }}</span>
              <VChip v-if="item.jenis === 'matpil'" size="x-small" color="info" label>Mapel Pilihan</VChip>
              <VIcon v-if="item.kunci_nilai" icon="tabler-lock" size="14" title="Nilai dikunci" />
            </div>
            <div class="text-body-2 text-wrap wali">{{ item.wali_kelas }}</div>
          </template>
          <template #item.mapel="{ item }">
            <VChip size="small" label :color="warnaSel(item.mapel_lengkap, item.mapel_total)">
              {{ item.mapel_lengkap }}/{{ item.mapel_total }} mapel
            </VChip>
          </template>
          <template v-for="kolom in ['catatan', 'absensi', 'ekskul', 'kokurikuler', 'kenaikan']" #[`item.${kolom}`]="{ item }"
            :key="kolom">
            <span v-if="!item[kolom]" class="text-disabled">–</span>
            <VChip v-else size="small" label :variant="kolom === 'kokurikuler' ? 'outlined' : 'tonal'"
              :color="kolom === 'kokurikuler' ? 'secondary' : warnaSel(item[kolom].isi, item[kolom].dari)">
              {{ item[kolom].dari === 0 ? 'tidak ada' : `${item[kolom].isi}/${item[kolom].dari}` }}
            </VChip>
          </template>
          <template #item.status="{ item }">
            <VChip size="small" :color="gayaStatus[item.status].warna" :prepend-icon="gayaStatus[item.status].ikon">
              {{ gayaStatus[item.status].teks }}
            </VChip>
          </template>

          <template #expanded-row="{ columns, item }">
            <tr>
              <td :colspan="columns.length" class="py-4 bg-var-theme-background">
                <div v-if="item.kurang.length" class="mb-3">
                  <div class="text-body-1 font-weight-medium mb-1">Yang masih kurang</div>
                  <ul class="ps-5">
                    <li v-for="k in item.kurang" :key="k">{{ k }}</li>
                  </ul>
                </div>
                <div v-else class="text-success mb-3">
                  <VIcon icon="tabler-circle-check" class="me-1" />Semua sudah lengkap, rapor siap dicetak.
                </div>
                <div class="d-flex align-center mb-2">
                  <span class="text-body-1 font-weight-medium">
                    {{ tampilSemuaMapel[item.rombongan_belajar_id] ? 'Semua mapel' : 'Mapel yang belum lengkap dinilai' }}
                  </span>
                  <VSpacer />
                  <VBtn size="small" variant="text"
                    @click.stop="tampilSemuaMapel[item.rombongan_belajar_id] = !tampilSemuaMapel[item.rombongan_belajar_id]">
                    {{ tampilSemuaMapel[item.rombongan_belajar_id] ? 'Hanya yang belum' : 'Tampilkan semua mapel' }}
                  </VBtn>
                </div>
                <VTable density="compact" class="border rounded text-wrap">
                  <thead>
                    <tr>
                      <th>Mata Pelajaran</th>
                      <th>Guru</th>
                      <th class="text-center">Sudah Dinilai</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="m in (tampilSemuaMapel[item.rombongan_belajar_id] ? item.mapel : mapelBelum(item))"
                      :key="m.nama + m.guru">
                      <td class="text-wrap">{{ m.nama }}</td>
                      <td class="text-wrap">{{ m.guru }}</td>
                      <td class="text-center">
                        <VChip size="x-small" label :color="warnaSel(m.dinilai, m.target)">
                          {{ m.dinilai }}/{{ m.target }} siswa
                        </VChip>
                      </td>
                    </tr>
                    <tr v-if="!(tampilSemuaMapel[item.rombongan_belajar_id] ? item.mapel : mapelBelum(item)).length">
                      <td colspan="3" class="text-center text-success">Semua mapel sudah lengkap dinilai.</td>
                    </tr>
                  </tbody>
                </VTable>
              </td>
            </tr>
          </template>
        </VDataTable>

        <VCardText class="text-body-2 text-disabled">
          Mapel agama hanya menghitung siswa yang beragama sesuai mapel. Ekskul dihitung per nilai ekskul (siswa bisa
          ikut lebih dari satu ekskul).
          <template v-if="data.pakai_kokurikuler">Kokurikuler hanya ditampilkan sebagai informasi, tidak menentukan status.</template>
          <template v-if="data.genap">Kenaikan kelas diperiksa karena ini semester genap.</template>
          Diperbarui {{ data.waktu }}.
        </VCardText>
      </template>

      <VCardText v-else-if="memuat" class="text-center py-10">
        <VProgressCircular :size="60" indeterminate color="primary" />
      </VCardText>
    </VCard>

    <VSnackbar v-model="snackbar.tampil" :color="snackbar.warna" location="top end" :timeout="4000">
      {{ snackbar.teks }}
    </VSnackbar>
  </section>
</template>

<style scoped>
.kesiapan :deep(td) {
  padding-block: 8px !important;
}

.kesiapan :deep(td),
.kesiapan :deep(th) {
  padding-inline: 10px !important;
}

.wali {
  max-inline-size: 240px;
}
</style>
