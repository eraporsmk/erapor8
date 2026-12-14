<script setup>
// Admin (menu Rapor) & Waka Kurikulum (menu Monitoring). Hak akses diperiksa server (403 untuk selain itu),
// karena meta router hanya bisa satu subject. Backend: AnalisisNilaiController (hanya membaca nilai akhir rapor).
definePage({
  meta: {
    action: 'read',
    subject: 'Web',
    title: 'Analisis Nilai',
  },
})

const KUNCI_BATAS = 'erapor-batas-tuntas'
const memuat = ref(true)
const data = ref(null)
const galat = ref('')
const tab = ref('kelas-mapel')
const batas = ref(Number(localStorage.getItem(KUNCI_BATAS)) || 75)
const snackbar = ref({ tampil: false, warna: 'success', teks: '' })

const muat = async () => {
  memuat.value = true
  galat.value = ''
  try {
    data.value = await $api('/analisis-nilai', { query: { semester_id: $semester.semester_id, batas: batas.value } })
  } catch (error) {
    galat.value = error?.response?._data?.message || 'Analisis nilai gagal dimuat.'
  } finally {
    memuat.value = false
  }
}
onMounted(muat)

// Batas tuntas: dimuat ulang setelah berhenti mengetik.
let jeda
watch(batas, val => {
  clearTimeout(jeda)
  const angka = Number(val)
  if (!(angka > 0 && angka <= 100))
    return
  localStorage.setItem(KUNCI_BATAS, String(angka))
  jeda = setTimeout(muat, 600)
})

// ---------------------------------------------------------------- Penyaring
const cari = ref('')
const filterTingkat = ref(null)
const hanyaPerhatian = ref(false)
const filterTanda = ref(null)
const pilihanTingkat = computed(() => [...new Set((data.value?.pembelajaran || []).map(p => p.tingkat))].sort()
  .map(t => ({ title: `Kelas ${t}`, value: t })))
const pilihanTanda = computed(() => Object.entries(data.value?.tanda_label || {}).map(([value, title]) => ({ value, title })))
const cocok = (teks, ...isi) => !teks || isi.some(x => (x ?? '').toString().toLowerCase().includes(teks))

const daftarKelasMapel = computed(() => {
  const q = cari.value.trim().toLowerCase()
  return (data.value?.pembelajaran || []).filter(p =>
    (!filterTingkat.value || p.tingkat === filterTingkat.value)
    && (!hanyaPerhatian.value || p.tanda.length)
    && (!filterTanda.value || p.tanda.includes(filterTanda.value))
    && cocok(q, p.rombel, p.mapel, p.guru))
})
const daftarMapel = computed(() => (data.value?.mapel || []).filter(m => cocok(cari.value.trim().toLowerCase(), m.mapel)))
const daftarRombel = computed(() => (data.value?.rombel || []).filter(r =>
  (!filterTingkat.value || r.tingkat === filterTingkat.value) && cocok(cari.value.trim().toLowerCase(), r.rombel, r.wali_kelas)))
const daftarSiswa = computed(() => (data.value?.siswa || []).filter(s =>
  (!filterTingkat.value || s.tingkat === filterTingkat.value) && cocok(cari.value.trim().toLowerCase(), s.nama, s.nisn, s.kelas)))

// ---------------------------------------------------------------- Tampilan
const warnaTanda = { seragam: 'error', hampir_seragam: 'warning', nol: 'error', banyak_bawah: 'warning' }
const warnaRata = rata => (rata === null ? 'secondary' : rata < batas.value ? 'error' : rata < batas.value + 5 ? 'warning' : 'success')
const persen = (x, total) => (total ? Math.round(x * 100 / total) : 0)
const warnaSebaran = ['error', 'warning', 'info', 'primary', 'success']
const angka = x => (x === null || x === undefined ? '-' : String(x).replace('.', ','))

const headerKelasMapel = [
  { title: 'Rombel', key: 'rombel', minWidth: 120 },
  { title: 'Mata Pelajaran / Guru', key: 'mapel', minWidth: 260 },
  { title: 'Dinilai', key: 'dinilai', align: 'center' },
  { title: 'Rata-rata', key: 'rata', align: 'center' },
  { title: 'Rentang', key: 'min', align: 'center' },
  { title: 'Di Bawah Batas Tuntas', key: 'bawah', align: 'center' },
  { title: 'Tanda', key: 'tanda', sortable: false, minWidth: 170 },
  { title: '', key: 'data-table-expand', sortable: false },
]
const headerMapel = [
  { title: 'Mata Pelajaran', key: 'mapel' },
  { title: 'Kelas', key: 'kelas', align: 'center' },
  { title: 'Dinilai', key: 'dinilai', align: 'center' },
  { title: 'Rata-rata', key: 'rata', align: 'center' },
  { title: 'Terendah', key: 'min', align: 'center' },
  { title: 'Tertinggi', key: 'max', align: 'center' },
  { title: 'Di Bawah Batas Tuntas', key: 'bawah', align: 'center' },
  { title: 'Sebaran', key: 'sebaran', sortable: false, width: 220 },
]
const headerRombel = [
  { title: 'Rombel / Wali Kelas', key: 'rombel' },
  { title: 'Siswa', key: 'siswa', align: 'center' },
  { title: 'Rata-rata', key: 'rata', align: 'center' },
  { title: 'Siswa Ada Nilai di Bawah Batas Tuntas', key: 'siswa_bawah', align: 'center' },
  { title: 'Mapel Rata-rata Terendah', key: 'mapel_terendah', sortable: false },
]
const headerSiswa = [
  { title: 'Nama', key: 'nama' },
  { title: 'Kelas', key: 'kelas' },
  { title: 'Mapel di Bawah Batas Tuntas', key: 'jumlah_bawah', align: 'center' },
  { title: 'Rata-rata', key: 'rata', align: 'center' },
  { title: 'Rincian', key: 'mapel_bawah', sortable: false },
]

// ---------------------------------------------------------------- Dialog daftar siswa di bawah batas tuntas
const dialog = ref({ tampil: false, judul: '', sub: '', kelas: false, siswa: [] })
const urutNilai = (a, b) => a.nilai - b.nilai || a.nama.localeCompare(b.nama)
const lihatKelasMapel = p => {
  dialog.value = {
    tampil: true,
    judul: `${p.mapel} — ${p.rombel}`,
    sub: `${p.guru} · batas tuntas ${p.batas} · ${p.bawah} dari ${p.dinilai} siswa`,
    kelas: p.matpil, // rombel mapel pilihan berisi siswa dari beberapa kelas
    siswa: [...p.siswa_bawah].sort(urutNilai),
  }
}
const lihatMapel = m => {
  const kunci = m.mapel.trim().toLowerCase()
  const siswa = data.value.pembelajaran.filter(p => p.mapel.trim().toLowerCase() === kunci).flatMap(p => p.siswa_bawah)
  dialog.value = {
    tampil: true,
    judul: m.mapel,
    sub: `Semua kelas · batas tuntas ${data.value.batas} · ${m.bawah} dari ${m.dinilai} nilai`,
    kelas: true,
    siswa: siswa.sort(urutNilai),
  }
}
const lihatRombel = r => {
  dialog.value = {
    tampil: true,
    judul: `Kelas ${r.rombel}`,
    sub: `${r.wali_kelas} · batas tuntas ${data.value.batas} · ${r.siswa_bawah} dari ${r.siswa} siswa`,
    kelas: false,
    siswa: data.value.siswa.filter(x => x.kelas === r.rombel)
      .map(x => ({ nama: x.nama, nisn: x.nisn, kelas: x.kelas, mapel: x.mapel_bawah })),
  }
}

const mengunduh = ref(false)
const unduh = async () => {
  mengunduh.value = true
  try {
    const res = await $api.raw('/analisis-nilai/unduh', {
      query: { semester_id: $semester.semester_id, batas: batas.value },
      responseType: 'blob',
    })
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(res._data)
    tautan.download = `analisis-nilai-${data.value?.semester_id || ''}.xlsx`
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
        <VCardTitle>Analisis Nilai</VCardTitle>
        <VCardSubtitle class="text-wrap">
          Gambaran nilai akhir rapor{{ data ? ` — ${data.semester}` : '' }}: rata-rata, nilai di bawah batas tuntas, dan
          isian yang perlu dicek (misalnya semua siswa nilainya sama). Halaman ini hanya membaca data.
        </VCardSubtitle>
        <template #append>
          <div class="d-flex gap-2 flex-wrap">
            <VBtn variant="tonal" prepend-icon="tabler-file-spreadsheet" :loading="mengunduh" :disabled="!data" @click="unduh">
              Unduh Excel
            </VBtn>
            <VBtn prepend-icon="tabler-refresh" :loading="memuat" @click="muat">Muat Ulang</VBtn>
          </div>
        </template>
      </VCardItem>
      <VDivider />

      <VCardText v-if="galat">
        <VAlert type="error" variant="tonal">{{ galat }}</VAlert>
      </VCardText>
      <VCardText v-else-if="memuat && !data" class="text-center py-10">
        <VProgressCircular :size="60" indeterminate color="primary" />
      </VCardText>

      <template v-else-if="data">
        <!-- Ringkasan -->
        <VCardText>
          <VRow>
            <VCol cols="6" md="3">
              <div class="kotak pa-4 rounded">
                <div class="text-body-2">Rata-rata sekolah</div>
                <div class="text-h4" :class="`text-${warnaRata(data.ringkasan.rata)}`">{{ angka(data.ringkasan.rata) }}</div>
                <div class="text-caption">{{ data.ringkasan.nilai }} nilai, {{ data.ringkasan.kelas_mapel }} kelas-mapel</div>
              </div>
            </VCol>
            <VCol cols="6" md="3">
              <div class="kotak pa-4 rounded">
                <div class="text-body-2">Perlu dicek</div>
                <div class="text-h4" :class="data.ringkasan.perlu_perhatian ? 'text-warning' : 'text-success'">
                  {{ data.ringkasan.perlu_perhatian }}
                </div>
                <div class="text-caption">kelas-mapel bertanda</div>
              </div>
            </VCol>
            <VCol cols="6" md="3">
              <div class="kotak kotak-klik pa-4 rounded" title="Lihat daftar siswa" @click="tab = 'siswa'">
                <div class="d-flex align-center justify-space-between">
                  <span class="text-body-2">Siswa perlu perhatian</span>
                  <VIcon icon="tabler-eye" size="18" />
                </div>
                <div class="text-h4" :class="data.ringkasan.siswa_bawah ? 'text-error' : 'text-success'">
                  {{ data.ringkasan.siswa_bawah }}
                </div>
                <div class="text-caption">punya nilai di bawah batas tuntas</div>
              </div>
            </VCol>
            <VCol cols="6" md="3">
              <div class="kotak pa-4 rounded">
                <div class="d-flex align-center justify-space-between">
                  <span class="text-body-2">Batas tuntas</span>
                  <VTooltip location="top" max-width="280">
                    <template #activator="{ props: p }">
                      <VIcon v-bind="p" icon="tabler-info-circle" size="18" />
                    </template>
                    Nilai di bawah angka ini dihitung belum tuntas. Bila KKM pembelajaran diisi (> 0), KKM itu yang
                    dipakai. Tersimpan di browser ini.
                  </VTooltip>
                </div>
                <AppTextField v-model.number="batas" type="number" min="1" max="100" density="compact" class="mt-2" />
              </div>
            </VCol>
          </VRow>
          <div class="mt-4">
            <div class="text-body-2 mb-1">Sebaran seluruh nilai</div>
            <div class="sebaran d-flex rounded overflow-hidden">
              <VTooltip v-for="(jml, i) in data.ringkasan.sebaran" :key="i" location="top">
                <template #activator="{ props: p }">
                  <div v-if="jml" v-bind="p" :class="`bg-${warnaSebaran[i]}`"
                    :style="{ width: `${persen(jml, data.ringkasan.nilai)}%`, minWidth: '6px' }" />
                </template>
                {{ data.sebaran_label[i] }}: {{ jml }} nilai ({{ persen(jml, data.ringkasan.nilai) }}%)
              </VTooltip>
            </div>
            <div class="d-flex flex-wrap gap-3 mt-2">
              <span v-for="(label, i) in data.sebaran_label" :key="label" class="text-caption d-flex align-center gap-1">
                <span class="titik rounded-circle" :class="`bg-${warnaSebaran[i]}`" />{{ label }}: {{ data.ringkasan.sebaran[i] }}
              </span>
            </div>
          </div>
        </VCardText>
        <VDivider />

        <VTabs v-model="tab" class="px-4">
          <VTab value="kelas-mapel" prepend-icon="tabler-table">Per Kelas & Mapel</VTab>
          <VTab value="mapel" prepend-icon="tabler-book">Rekap Mapel</VTab>
          <VTab value="rombel" prepend-icon="tabler-school">Rekap Kelas</VTab>
          <VTab value="siswa" prepend-icon="tabler-user-exclamation">
            Siswa Perlu Perhatian
            <VChip v-if="data.siswa.length" size="x-small" color="error" class="ms-2">{{ data.siswa.length }}</VChip>
          </VTab>
        </VTabs>
        <VDivider />

        <!-- Penyaring -->
        <VCardText>
          <VRow>
            <VCol cols="12" md="4">
              <AppTextField v-model="cari" placeholder="Cari rombel, mapel, guru, siswa" prepend-inner-icon="tabler-search"
                clearable clear-icon="tabler-x" />
            </VCol>
            <VCol v-if="tab !== 'mapel'" cols="6" md="2">
              <AppSelect v-model="filterTingkat" :items="pilihanTingkat" placeholder="Semua tingkat" clearable
                clear-icon="tabler-x" />
            </VCol>
            <template v-if="tab === 'kelas-mapel'">
              <VCol cols="6" md="3">
                <AppSelect v-model="filterTanda" :items="pilihanTanda" placeholder="Semua tanda" clearable clear-icon="tabler-x" />
              </VCol>
              <VCol cols="12" md="3" class="d-flex align-center">
                <VSwitch v-model="hanyaPerhatian" label="Hanya yang bertanda" hide-details />
              </VCol>
            </template>
          </VRow>
        </VCardText>

        <VWindow v-model="tab" class="disable-tab-transition">
          <!-- Per kelas & mapel -->
          <VWindowItem value="kelas-mapel">
            <VDataTable :headers="headerKelasMapel" :items="daftarKelasMapel" item-value="pembelajaran_id" show-expand
              :items-per-page="25" density="comfortable" no-data-text="Tidak ada yang cocok">
              <template #item.rombel="{ item }">
                <div class="font-weight-medium">{{ item.rombel }}</div>
                <div v-if="item.matpil" class="text-caption">Mapel Pilihan</div>
              </template>
              <template #item.mapel="{ item }">
                <div>{{ item.mapel }}</div>
                <div class="text-caption text-medium-emphasis">{{ item.guru }}</div>
              </template>
              <template #item.dinilai="{ item }">{{ item.dinilai }}</template>
              <template #item.rata="{ item }">
                <span class="font-weight-medium" :class="`text-${warnaRata(item.rata)}`">{{ angka(item.rata) }}</span>
              </template>
              <template #item.min="{ item }">
                <span class="text-no-wrap">
                  <span :class="{ 'text-error font-weight-medium': item.min < item.batas }">{{ angka(item.min) }}</span>
                  – {{ angka(item.max) }}
                </span>
              </template>
              <template #item.bawah="{ item }">
                <VChip v-if="item.bawah" size="small" color="error" variant="tonal" append-icon="tabler-eye"
                  title="Lihat siswanya" @click.stop="lihatKelasMapel(item)">
                  {{ item.bawah }} ({{ item.persen_bawah }}%)
                </VChip>
                <span v-else class="text-success">0</span>
              </template>
              <template #item.tanda="{ item }">
                <div class="d-flex flex-wrap gap-1 py-1">
                  <VChip v-for="t in item.tanda" :key="t" size="x-small" :color="warnaTanda[t]" label>
                    {{ data.tanda_label[t] }}
                  </VChip>
                </div>
              </template>
              <template #expanded-row="{ columns, item }">
                <tr>
                  <td :colspan="columns.length" class="py-4 bg-var-theme-background">
                    <VRow>
                      <VCol cols="12" md="5">
                        <div class="text-body-2 font-weight-medium mb-2">Sebaran nilai</div>
                        <div v-for="(jml, i) in item.sebaran" :key="i" class="d-flex align-center gap-2 mb-1">
                          <span class="text-caption label-sebaran">{{ data.sebaran_label[i] }}</span>
                          <VProgressLinear :model-value="persen(jml, item.dinilai)" :color="warnaSebaran[i]" height="10" rounded />
                          <span class="text-caption jumlah-sebaran">{{ jml }}</span>
                        </div>
                        <div class="text-caption text-medium-emphasis mt-2">
                          Simpangan baku {{ angka(item.sd) }} · batas tuntas {{ item.batas }} · {{ item.dinilai }} dari
                          {{ item.siswa }} siswa dinilai
                        </div>
                      </VCol>
                      <VCol cols="12" md="7">
                        <div class="text-body-2 font-weight-medium mb-2">Siswa di bawah batas tuntas</div>
                        <div v-if="!item.siswa_bawah.length" class="text-body-2 text-success">Semua siswa tuntas.</div>
                        <div v-else class="d-flex flex-wrap gap-2">
                          <VChip v-for="(s, i) in item.siswa_bawah" :key="i" size="small" color="error" variant="tonal">
                            {{ s.nama }} · {{ angka(s.nilai) }}
                          </VChip>
                        </div>
                      </VCol>
                    </VRow>
                  </td>
                </tr>
              </template>
            </VDataTable>
          </VWindowItem>

          <!-- Rekap mapel -->
          <VWindowItem value="mapel">
            <VDataTable :headers="headerMapel" :items="daftarMapel" :items-per-page="25" density="comfortable"
              no-data-text="Tidak ada yang cocok">
              <template #item.rata="{ item }">
                <span class="font-weight-medium" :class="`text-${warnaRata(item.rata)}`">{{ angka(item.rata) }}</span>
              </template>
              <template #item.min="{ item }">{{ angka(item.min) }}</template>
              <template #item.max="{ item }">{{ angka(item.max) }}</template>
              <template #item.bawah="{ item }">
                <VChip v-if="item.bawah" size="small" color="error" variant="tonal" append-icon="tabler-eye"
                  title="Lihat siswanya" @click="lihatMapel(item)">
                  {{ item.bawah }} ({{ item.persen_bawah }}%)
                </VChip>
                <span v-else class="text-success">0</span>
              </template>
              <template #item.sebaran="{ item }">
                <div class="sebaran sebaran-kecil d-flex rounded overflow-hidden">
                  <div v-for="(jml, i) in item.sebaran" v-show="jml" :key="i" :class="`bg-${warnaSebaran[i]}`"
                    :style="{ width: `${persen(jml, item.dinilai)}%`, minWidth: '4px' }"
                    :title="`${data.sebaran_label[i]}: ${jml}`" />
                </div>
              </template>
            </VDataTable>
          </VWindowItem>

          <!-- Rekap kelas -->
          <VWindowItem value="rombel">
            <VDataTable :headers="headerRombel" :items="daftarRombel" :items-per-page="25" density="comfortable"
              no-data-text="Tidak ada yang cocok">
              <template #item.rombel="{ item }">
                <div class="font-weight-medium">{{ item.rombel }}</div>
                <div class="text-caption text-medium-emphasis">{{ item.wali_kelas }}</div>
              </template>
              <template #item.rata="{ item }">
                <span class="font-weight-medium" :class="`text-${warnaRata(item.rata)}`">{{ angka(item.rata) }}</span>
              </template>
              <template #item.siswa_bawah="{ item }">
                <VChip v-if="item.siswa_bawah" size="small" color="error" variant="tonal" append-icon="tabler-eye"
                  title="Lihat siswanya" @click="lihatRombel(item)">
                  {{ item.siswa_bawah }}
                </VChip>
                <span v-else class="text-success">0</span>
              </template>
              <template #item.mapel_terendah="{ item }">
                <span v-if="item.mapel_terendah">{{ item.mapel_terendah.mapel }} ({{ angka(item.mapel_terendah.rata) }})</span>
                <span v-else>-</span>
              </template>
            </VDataTable>
          </VWindowItem>

          <!-- Siswa perlu perhatian -->
          <VWindowItem value="siswa">
            <VCardText v-if="!data.siswa.length" class="pt-0">
              <VAlert type="success" variant="tonal">Tidak ada siswa dengan nilai di bawah batas tuntas {{ data.batas }}.</VAlert>
            </VCardText>
            <VDataTable v-else :headers="headerSiswa" :items="daftarSiswa" :items-per-page="25" density="comfortable"
              no-data-text="Tidak ada yang cocok">
              <template #item.nama="{ item }">
                <div class="font-weight-medium">{{ item.nama }}</div>
                <div class="text-caption text-medium-emphasis">{{ item.nisn }}</div>
              </template>
              <template #item.jumlah_bawah="{ item }">
                <VChip size="small" color="error" variant="tonal">{{ item.jumlah_bawah }}</VChip>
              </template>
              <template #item.rata="{ item }">
                <span :class="`text-${warnaRata(item.rata)}`">{{ angka(item.rata) }}</span>
              </template>
              <template #item.mapel_bawah="{ item }">
                <div class="d-flex flex-wrap gap-1 py-2">
                  <VChip v-for="(m, i) in item.mapel_bawah" :key="i" size="small" variant="outlined">
                    {{ m.mapel }} · {{ angka(m.nilai) }}
                  </VChip>
                </div>
              </template>
            </VDataTable>
          </VWindowItem>
        </VWindow>
      </template>
    </VCard>
    <VDialog v-model="dialog.tampil" max-width="640" scrollable>
      <VCard>
        <VCardItem class="pb-2">
          <VCardTitle class="text-wrap">Di bawah batas tuntas: {{ dialog.judul }}</VCardTitle>
          <VCardSubtitle class="text-wrap">{{ dialog.sub }}</VCardSubtitle>
          <template #append>
            <IconBtn @click="dialog.tampil = false">
              <VIcon icon="tabler-x" />
            </IconBtn>
          </template>
        </VCardItem>
        <VDivider />
        <VCardText class="pa-0">
          <VTable density="comfortable" fixed-header>
            <thead>
              <tr>
                <th style="width: 48px">No</th>
                <th>Nama</th>
                <th v-if="dialog.kelas">Kelas</th>
                <th class="text-center">{{ dialog.siswa[0]?.mapel ? 'Mapel di bawah batas tuntas' : 'Nilai' }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="(x, i) in dialog.siswa" :key="i">
                <td>{{ i + 1 }}</td>
                <td>
                  <div class="font-weight-medium">{{ x.nama }}</div>
                  <div class="text-caption text-medium-emphasis">{{ x.nisn }}</div>
                </td>
                <td v-if="dialog.kelas">{{ x.kelas }}</td>
                <td class="text-center">
                  <div v-if="x.mapel" class="d-flex flex-wrap gap-1 py-2">
                    <VChip v-for="(m, j) in x.mapel" :key="j" size="small" variant="outlined">{{ m.mapel }} · {{ angka(m.nilai) }}</VChip>
                  </div>
                  <span v-else class="text-error font-weight-medium">{{ angka(x.nilai) }}</span>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCardText>
      </VCard>
    </VDialog>
    <VSnackbar v-model="snackbar.tampil" :color="snackbar.warna" location="top end">{{ snackbar.teks }}</VSnackbar>
  </section>
</template>

<style scoped>
.kotak {
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  block-size: 100%;
}

.kotak-klik {
  cursor: pointer;
}

.kotak-klik:hover {
  border-color: rgb(var(--v-theme-primary));
}

.sebaran {
  block-size: 14px;
  background: rgba(var(--v-theme-on-surface), 0.06);
}

.sebaran-kecil {
  block-size: 10px;
  min-inline-size: 180px;
}

.titik {
  display: inline-block;
  block-size: 8px;
  inline-size: 8px;
}

.label-sebaran {
  inline-size: 52px;
}

.jumlah-sebaran {
  inline-size: 32px;
  text-align: end;
}
</style>
