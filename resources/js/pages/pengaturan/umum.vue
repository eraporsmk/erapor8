<script setup>
import { Indonesian } from "flatpickr/dist/l10n/id.js";
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Pengaturan Umum',
  },
})
const refVForm = ref();
const form = ref({
  semester_id: undefined,
  tanggal_rapor: undefined,
  tanggal_rapor_kelas_akhir: undefined,
  zona: undefined,
  kepala_sekolah: undefined,
  jabatan: undefined,
  rombel_4_tahun: [],
  url_dapodik: undefined,
  token_dapodik: undefined,
  photo: undefined,
  bg_login: undefined,
  logo_dinas: undefined,
  kop_gambar: undefined,
  ttd_kepsek: undefined,
  ttd_tinggi: undefined,
  ttd_lebar: undefined,
  ttd_top: undefined,
  ttd_left: undefined,
  ttd_kepsek_cover: true,
  ttd_walas_rapor: true,
  pindah_ttd_kepsek: false,
  pindah_nama_kepsek: false,
  foto_rapor: false,
  foto_cover: { lebar: 30, tinggi: 40, x: 0, y: 0 },
  transkrip_foto: false,
  transkrip_foto_atur: { lebar: 30, tinggi: 40, x: 0, y: 0 },
})
onMounted(async () => {
  await fetchData();
});
const data_semester = ref([])
const data_guru = ref([])
const data_rombel = ref([])
const loadingBody = ref(true)
const isAlertDialogVisible = ref(false)
const notif = ref({
  color: '',
  title: '',
  text: '',
})
const bgLogin = ref()
const tddKepsek = ref()
// Kop Transkrip Nilai: logo dinas (kiri kop otomatis) & gambar kop jadi (dipakai utuh bila ada)
const logoDinas = ref()
const kopGambar = ref()
// Pas foto di cover: batas & bawaan dari server, siswa contoh untuk pratinjau PDF
const fotoCoverBatas = ref()
const fotoCoverBawaan = ref()
const contohCover = ref(null)
const fotoTranskripBatas = ref()
const fotoTranskripBawaan = ref()
const fetchData = async () => {
  try {
    const response = await useApi(createUrl('/setting', {
      query: {
        sekolah_id: $user.sekolah_id,
        semester_id: $semester.semester_id,
      },
    }))
    let getData = response.data.value
    data_semester.value = getData.semester
    data_guru.value = getData.data_guru
    data_rombel.value = getData.data_rombel
    bgLogin.value = getData.bg_login
    tddKepsek.value = getData.ttd_kepsek
    logoDinas.value = getData.logo_dinas
    kopGambar.value = getData.kop_gambar
    form.value.semester_id = getData.semester_id;
    form.value.tanggal_rapor = getData.tanggal_rapor
    form.value.tanggal_rapor_kelas_akhir = getData.tanggal_rapor_kelas_akhir
    form.value.zona = getData.zona
    form.value.kepala_sekolah = getData.kepala_sekolah
    form.value.jabatan = getData.jabatan
    form.value.rombel_4_tahun = getData.rombel_4_tahun
    form.value.url_dapodik = getData.url_dapodik
    form.value.token_dapodik = getData.token_dapodik
    form.value.ttd_tinggi = getData.ttd_tinggi
    form.value.ttd_lebar = getData.ttd_lebar
    form.value.ttd_top = getData.ttd_top
    form.value.ttd_left = getData.ttd_left
    form.value.ttd_kepsek_cover = getData.ttd_kepsek_cover !== false
    form.value.ttd_walas_rapor = getData.ttd_walas_rapor !== false
    form.value.pindah_ttd_kepsek = !!getData.pindah_ttd_kepsek
    form.value.pindah_nama_kepsek = !!getData.pindah_nama_kepsek
    form.value.foto_rapor = !!getData.foto_rapor
    if (getData.foto_cover) form.value.foto_cover = { ...getData.foto_cover }
    fotoCoverBatas.value = getData.foto_cover_batas
    fotoCoverBawaan.value = getData.foto_cover_bawaan
    contohCover.value = getData.contoh_cover
    form.value.transkrip_foto = !!getData.transkrip_foto
    if (getData.transkrip_foto_atur) form.value.transkrip_foto_atur = { ...getData.transkrip_foto_atur }
    fotoTranskripBatas.value = getData.transkrip_foto_batas
    fotoTranskripBawaan.value = getData.transkrip_foto_bawaan
    if (getData.logo_sekolah) {
      logo_sekolah.value = getData.logo_sekolah
    }
  } catch (error) {
    console.error(error);
  } finally {
    loadingBody.value = false;
  }
}
const data_zona = ref([
  { value: 'Asia/Jakarta', title: 'Waktu Indonesia Barat (WIB)' },
  { value: 'Asia/Makassar', title: 'Waktu Indonesia Tengah (WITA)' },
  { value: 'Asia/Jayapura', title: 'Waktu Indonesia Timur (WIT)' },
])
const jabatan = ref([
  { value: 'Kepala Sekolah', title: 'Kepala Sekolah' },
  { value: 'Plt. Kepala Sekolah', title: 'PLT Kepala Sekolah' },
  { value: 'Plh. Kepala Sekolah', title: 'PLH Kepala Sekolah' },
])
const logo_sekolah = ref('/images/logo/tutwuri.png')
const onFormSubmit = () => {
  refVForm.value?.validate().then(({ valid: isValid }) => {
    if (isValid) {
      submitForm()
    }
  });
}
const errors = ref({
  jabatan: undefined,
  semester_id: undefined,
  zona: undefined,
  photo: undefined,
  bg_login: undefined,
  logo_dinas: undefined,
  kop_gambar: undefined,
  ttd_kepsek: undefined,
  ttd_lebar: undefined,
  ttd_tinggi: undefined,
  ttd_top: undefined,
  ttd_left: undefined,
})
const submitForm = async () => {
  const dataForm = new FormData();
  dataForm.append('photo', (form.value.photo) ? form.value.photo : '');
  dataForm.append('bg_login', (form.value.bg_login) ? form.value.bg_login : '');
  dataForm.append('logo_dinas', (form.value.logo_dinas) ? form.value.logo_dinas : '');
  dataForm.append('kop_gambar', (form.value.kop_gambar) ? form.value.kop_gambar : '');
  dataForm.append('ttd_kepsek', (form.value.ttd_kepsek) ? form.value.ttd_kepsek : '');
  dataForm.append('ttd_lebar', (form.value.ttd_lebar) ? form.value.ttd_lebar : '');
  dataForm.append('ttd_tinggi', (form.value.ttd_tinggi) ? form.value.ttd_tinggi : '');
  dataForm.append('ttd_top', (form.value.ttd_top) ? form.value.ttd_top : '');
  dataForm.append('ttd_left', (form.value.ttd_left) ? form.value.ttd_left : '');
  dataForm.append('ttd_kepsek_cover', form.value.ttd_kepsek_cover ? '1' : '0');
  dataForm.append('ttd_walas_rapor', form.value.ttd_walas_rapor ? '1' : '0');
  dataForm.append('pindah_ttd_kepsek', form.value.pindah_ttd_kepsek ? '1' : '0');
  dataForm.append('pindah_nama_kepsek', form.value.pindah_nama_kepsek ? '1' : '0');
  dataForm.append('foto_rapor', form.value.foto_rapor ? '1' : '0');
  dataForm.append('foto_cover', JSON.stringify(form.value.foto_cover));
  dataForm.append('transkrip_foto', form.value.transkrip_foto ? '1' : '0');
  dataForm.append('transkrip_foto_atur', JSON.stringify(form.value.transkrip_foto_atur));
  dataForm.append('semester_id', form.value.semester_id);
  dataForm.append('sekolah_id', $user.sekolah_id);
  dataForm.append('semester_aktif', $semester.semester_id);
  dataForm.append('tanggal_rapor_pts', (form.value.tanggal_rapor_pts) ? form.value.tanggal_rapor_pts : '')
  dataForm.append('tanggal_rapor', (form.value.tanggal_rapor) ? form.value.tanggal_rapor : '')
  dataForm.append('tanggal_rapor_kelas_akhir', (form.value.tanggal_rapor_kelas_akhir) ? form.value.tanggal_rapor_kelas_akhir : '')
  dataForm.append('zona', (form.value.zona) ? form.value.zona : '')
  dataForm.append('kepala_sekolah', (form.value.kepala_sekolah) ? form.value.kepala_sekolah : '')
  dataForm.append('jabatan', (form.value.jabatan) ? form.value.jabatan : '')
  dataForm.append('rombel_4_tahun', JSON.stringify(form.value.rombel_4_tahun))
  dataForm.append('url_dapodik', (form.value.url_dapodik) ? form.value.url_dapodik : '')
  dataForm.append('token_dapodik', (form.value.token_dapodik) ? form.value.token_dapodik : '')
  await $api('/setting/update', {
    method: 'POST',
    body: dataForm,
    onResponse({ request, response, options }) {
      let getData = response._data
      if (getData.errors) {
        errors.value = getData.errors
      } else {
        isAlertDialogVisible.value = true
        notif.value = {
          color: getData.color,
          title: getData.title,
          text: getData.text,
        }
      }
    }
  })
}
const confirmAlert = () => {
  fetchData()
  form.value.photo = null
  form.value.bg_login = null
  form.value.logo_dinas = null
  form.value.kop_gambar = null
  form.value.ttd_kepsek = null
}
const dateConfig = ref({
  locale: Indonesian,
  altFormat: "j F Y",
  altInput: true,
});
// perTahun: TTD kepala sekolah berlaku per tahun pelajaran → hapus hanya tahun ini, sekolah ini
const resetSetting = async (data, perSekolah = false, perTahun = false) => {
  await $api('/setting/reset-setting', {
    method: 'POST',
    body: {
      data: data,
      ...(perSekolah ? { sekolah_id: $user.sekolah_id } : {}),
      ...(perTahun ? { semester_id: $semester.semester_id } : {}),
    },
    onResponse() {
      fetchData()
    }
  })
}
</script>
<template>
  <section>
    <VCard title="Pengaturan Umum">
      <VDivider />
      <VCardText class="text-center" v-if="loadingBody">
        <VProgressCircular :size="60" indeterminate color="error" />
      </VCardText>
      <VCardText v-else>
        <VForm ref="refVForm" @submit.prevent="onFormSubmit">
          <VRow>
            <VCol cols="7">
              <VRow>
                <VCol cols="12" md="6">
                  <AppSelect v-model="form.semester_id" :items="data_semester" :rules="[requiredValidator]"
                    placeholder="== Pilih Semester ==" label="Periode Aktif" name="semester_id" item-title="nama"
                    item-value="semester_id" require />
                </VCol>
                <VCol cols="12" md="6">
                  <AppDateTimePicker v-model="form.tanggal_rapor" label="Tanggal Rapor Semester"
                    placeholder="== Pilih Tanggal Rapor Semester ==" :config="dateConfig" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppDateTimePicker v-model="form.tanggal_rapor_kelas_akhir" label="Tanggal Rapor Kelas Akhir"
                    placeholder="== Pilih Tanggal Rapor Kelas Akhir ==" :config="dateConfig" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect v-model="form.zona" :items="data_zona" :rules="[requiredValidator]"
                    placeholder="== Pilih Zona Waktu ==" label="Zona Waktu" name="zona" require />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect v-model="form.kepala_sekolah" :items="data_guru" :rules="[requiredValidator]"
                    placeholder="== Pilih Kepala Sekolah ==" label="Kepala Sekolah" name="kepala_sekolah"
                    item-title="nama_lengkap" item-value="guru_id" require />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect v-model="form.jabatan" :items="jabatan" :rules="[requiredValidator]"
                    placeholder="== Pilih Semester ==" label="Jabatan Kepala Sekolah" name="jabatan" require />
                </VCol>
                <VCol cols="12" md="6">
                  <AppSelect v-model="form.rombel_4_tahun" chips multiple closable-chips :items="data_rombel"
                    placeholder="== Pilih Rombel 4 Tahun ==" label="Rombel 4 Tahun" name="rombel_4_tahun"
                    item-title="nama" item-value="rombongan_belajar_id" require />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField v-model="form.url_dapodik" label="URL Dapodik"
                    placeholder="Contoh: http://localhost:5774 (tanpa garis miring di akhir!)" />
                </VCol>
                <VCol cols="12" md="6">
                  <AppTextField v-model="form.token_dapodik" label="Token Web Services Dapodik"
                    placeholder="Token Web Services Dapodik" />
                </VCol>
                <VCol cols="12">
                  <VDivider class="mb-4" />
                  <h5 class="text-h5 d-flex align-center gap-2 mb-1">
                    <VIcon icon="tabler-signature" />Tanda Tangan
                  </h5>
                  <p class="text-body-2 mb-0">Semua pengaturan tanda tangan di rapor yang dicetak.</p>
                </VCol>
                <VCol cols="12">
                  <VCard variant="outlined">
                    <VCardText>
                      <h6 class="text-h6 mb-1">Kepala Sekolah</h6>
                      <p class="text-body-2 mb-3">
                        Scan TTD, tinggi, lebar &amp; margin berlaku untuk satu tahun pelajaran {{ $semester.nama.split(' ')[0] }}
                        (semester Ganjil &amp; Genap). Tahun pelajaran berikutnya diunggah/diatur lagi.
                      </p>
                      <VRow>
                        <VCol cols="12" md="6">
                          <div v-if="tddKepsek" class="ttd-kepsek-pratinjau mb-2">
                            <img :src="tddKepsek" alt="Scan TTD Kepala Sekolah">
                          </div>
                          <VFileInput id="ttd_kepsek" v-model="form.ttd_kepsek" :error-messages="errors.ttd_kepsek"
                            accept="image/*" :label="tddKepsek ? 'Ganti Scan TTD Kepala Sekolah' : 'Unggah Scan TTD Kepala Sekolah'">
                            <template v-if="tddKepsek" #append>
                              <VIcon icon="tabler-trash" color="error" size="26" @click="resetSetting('ttd_kepsek', true, true)" />
                            </template>
                          </VFileInput>
                        </VCol>
                        <VCol cols="12" md="6">
                          <VSwitch v-model="form.ttd_kepsek_cover" label="Tampilkan TTD Kepala Sekolah di Cover"
                            hide-details class="mb-1" />
                          <p class="text-caption text-medium-emphasis mb-0">
                            Halaman identitas peserta didik. Bila mati, TTD tidak dicetak walau scan sudah diunggah.
                          </p>
                        </VCol>
                        <VCol cols="6" md="3">
                          <AppTextField v-model="form.ttd_tinggi" label="Tinggi TTD" placeholder="Tinggi"
                            :error-messages="errors.ttd_tinggi" />
                        </VCol>
                        <VCol cols="6" md="3">
                          <AppTextField v-model="form.ttd_lebar" label="Lebar TTD" placeholder="Lebar"
                            :error-messages="errors.ttd_lebar" />
                        </VCol>
                        <VCol cols="6" md="3">
                          <AppTextField v-model="form.ttd_top" label="Minus Margin Atas" placeholder="Margin atas"
                            :error-messages="errors.ttd_top" />
                        </VCol>
                        <VCol cols="6" md="3">
                          <AppTextField v-model="form.ttd_left" label="Minus Margin Kiri" placeholder="Margin kiri"
                            :error-messages="errors.ttd_left" />
                        </VCol>
                      </VRow>
                    </VCardText>
                  </VCard>
                </VCol>
                <VCol cols="12" md="6">
                  <VCard variant="outlined" class="h-100">
                    <VCardText>
                      <h6 class="text-h6 mb-1">Wali Kelas</h6>
                      <p class="text-body-2 mb-2">
                        Tanda tangan diunggah & diatur ukuran/posisinya oleh tiap wali kelas (menu Wali Kelas → Tanda
                        Tangan).
                      </p>
                      <VSwitch v-model="form.ttd_walas_rapor" label="Tampilkan TTD Wali Kelas di Rapor" hide-details
                        class="mb-2" />
                      <VBtn size="small" variant="tonal" prepend-icon="tabler-list-details"
                        :to="{ name: 'pengaturan-tanda-tangan-wali-kelas' }">
                        Lihat Semua TTD Wali Kelas
                      </VBtn>
                    </VCardText>
                  </VCard>
                </VCol>
                <VCol cols="12" md="6">
                  <VCard variant="outlined" class="h-100">
                    <VCardText>
                      <h6 class="text-h6 mb-1">Lembar Keterangan Pindah Sekolah</h6>
                      <p class="text-body-2 mb-2">
                        Kolom Kepala Sekolah di rapor pelengkap. Bila mati, kolom tetap berupa garis kosong untuk diisi
                        tangan.
                      </p>
                      <VSwitch v-model="form.pindah_ttd_kepsek" label="Tampilkan Scan TTD Kepala Sekolah" hide-details
                        class="mb-2" />
                      <VSwitch v-model="form.pindah_nama_kepsek" label="Tampilkan Nama & NIP Kepala Sekolah" hide-details />
                    </VCardText>
                  </VCard>
                </VCol>
                <VCol cols="12">
                  <VDivider class="mb-4" />
                  <h5 class="text-h5 d-flex align-center gap-2 mb-1">
                    <VIcon icon="tabler-id-badge-2" />Pas Foto di Cover
                  </h5>
                  <p class="text-body-2 mb-0">Ukuran &amp; letak kotak pas foto di halaman Identitas Peserta Didik.</p>
                </VCol>
                <VCol cols="12">
                  <FotoCoverAtur v-model="form.foto_cover" v-model:tampil="form.foto_rapor"
                    :batas="fotoCoverBatas" :bawaan="fotoCoverBawaan" :contoh="contohCover"
                    @notif="n => { notif = n; isAlertDialogVisible = true }" />
                </VCol>
                <VCol cols="12">
                  <VDivider class="mb-4" />
                  <h5 class="text-h5 d-flex align-center gap-2 mb-1">
                    <VIcon icon="tabler-file-certificate" />Pas Foto di Transkrip
                  </h5>
                  <p class="text-body-2 mb-0">Kotak pas foto di samping tanda tangan Transkrip Nilai.</p>
                </VCol>
                <VCol cols="12">
                  <FotoCoverAtur v-model="form.transkrip_foto_atur" v-model:tampil="form.transkrip_foto" jenis="transkrip"
                    :batas="fotoTranskripBatas" :bawaan="fotoTranskripBawaan" :contoh="contohCover"
                    @notif="n => { notif = n; isAlertDialogVisible = true }" />
                </VCol>
                <VCol cols="12" class="d-flex gap-4">
                  <VBtn type="submit">
                    Simpan
                  </VBtn>
                </VCol>
              </VRow>
            </VCol>
            <VCol cols="5">
              <VRow>
                <VCol cols="12">
                  <VImg alt="Logo Sekolah" :src="logo_sekolah" max-width="150" max-height="150" class="mx-auto mb-6" />
                  <VFileInput v-model="form.photo" :error-messages="errors.photo" accept="image/*"
                    label="Unggah Logo Sekolah" />
                </VCol>
                <VCol cols="12">
                  <label class="v-label text-body-2 text-high-emphasis" for="bg_login">Kustom Background (Laman Login
                    &amp; Register)</label>
                  <VFileInput id="bg_login" v-model="form.bg_login" :error-messages="errors.bg_login" accept="image/*"
                    label="Unggah Kustom Background" v-if="bgLogin">
                    <template v-slot:append>
                      <VIcon icon="tabler-trash" color="error" size="26" @click="resetSetting('bg_login')" />
                    </template>
                  </VFileInput>
                  <VFileInput id="bg_login" v-model="form.bg_login" :error-messages="errors.bg_login" accept="image/*"
                    label="Unggah Kustom Background" v-else />
                </VCol>
                <VCol cols="12">
                  <h6 class="text-h6 mb-1">Kop Transkrip Nilai</h6>
                  <p class="text-body-2 mb-3">
                    Tanpa Gambar Kop, kop dibuat otomatis: Logo Dinas (kiri) &middot; PEMERINTAH PROVINSI &middot;
                    DINAS PENDIDIKAN &middot; nama &amp; alamat sekolah &middot; Logo Sekolah (kanan).
                  </p>
                  <VImg v-if="logoDinas" alt="Logo Dinas" :src="logoDinas" max-height="90" class="mb-2" />
                  <VFileInput v-model="form.logo_dinas" :error-messages="errors.logo_dinas" accept="image/*"
                    label="Unggah Logo Dinas (kosong = logo Tut Wuri)">
                    <template v-if="logoDinas" #append>
                      <VIcon icon="tabler-trash" color="error" size="26" @click="resetSetting('logo_dinas', true)" />
                    </template>
                  </VFileInput>
                </VCol>
                <VCol cols="12">
                  <VImg v-if="kopGambar" alt="Gambar Kop" :src="kopGambar" class="mb-2" />
                  <VFileInput v-model="form.kop_gambar" :error-messages="errors.kop_gambar" accept="image/*"
                    label="Unggah Gambar Kop (opsional, ±2000 × 300 px)">
                    <template v-if="kopGambar" #append>
                      <VIcon icon="tabler-trash" color="error" size="26" @click="resetSetting('kop_gambar', true)" />
                    </template>
                  </VFileInput>
                </VCol>
              </VRow>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
    <AlertDialog v-model:isDialogVisible="isAlertDialogVisible" :confirm-color="notif.color"
      :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmAlert"></AlertDialog>
  </section>
</template>

<style scoped>
.ttd-kepsek-pratinjau {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 70px;
  padding: 4px;
  border: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 6px;
  background: #fff;
}

.ttd-kepsek-pratinjau img {
  max-width: 100%;
  max-height: 100%;
  object-fit: contain;
}
</style>
