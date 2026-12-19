<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Backup Restore Database',
  },
})
onMounted(async () => {
  await fetchData();
});
const loadingBody = ref(true)
const btnLoading = ref(false)
const listBackup = ref([])
const availableSemesters = ref([])
const basePath = ref()
const folder = ref()
const db = ref({})
const data = ref()
const fetchData = async () => {
  try {
    const response = await useApi(createUrl('/setting', {
      query: {
        data: 'backup',
        semester_id: $semester.semester_id,
      },
    }))
    let getData = response.data.value
    listBackup.value = getData.files
    availableSemesters.value = getData.semesters ?? []
    basePath.value = getData.path
    folder.value = getData.folder
    db.value = getData.db
  } catch (error) {
    console.error(error);
  } finally {
    loadingBody.value = false;
  }
}
const prosesBackup = async () => {
  btnLoading.value = true
  try {
    const res = await $api('/setting/proses-backup', {
      method: 'POST',
      body: { semester_id: $semester.semester_id },
    })
    data.value = res
    await fetchData()
  } finally {
    btnLoading.value = false
  }
}
const isSemesterBackupVisible = ref(false)
const selectedBackupSemesters = ref([])
const openSemesterBackupDialog = () => {
  selectedBackupSemesters.value = availableSemesters.value.length ? [availableSemesters.value[0].semester_id] : []
  isSemesterBackupVisible.value = true
}
const confirmSemesterBackup = async () => {
  if (!selectedBackupSemesters.value.length) return
  btnLoading.value = true
  try {
    const res = await $api('/setting/proses-backup', {
      method: 'POST',
      body: {
        mode: 'semester',
        semester_ids: selectedBackupSemesters.value,
        semester_id: $semester.semester_id,
      },
    })
    data.value = res
    isSemesterBackupVisible.value = false
    await fetchData()
  } catch (error) {
    data.value = error?.data ?? {
      exitCode: 1,
      message: 'Backup per-semester gagal dijalankan',
      output: [error?.data?.message ?? 'Terjadi kesalahan saat membuat backup per-semester.'],
    }
  } finally {
    btnLoading.value = false
  }
}
const form = ref({
  zip_file: null,
})
const errors = ref({
  zip_file: null,
})
const uploading = ref(false);
const progress = ref(0);
const uploadFile = async () => {
  if (!form.value.zip_file) return;
  errors.value.zip_file = null;
  uploading.value = true;
  progress.value = 0;
  const formData = new FormData();
  formData.append("zip_file", form.value.zip_file);
  formData.append("semester_id", $semester.semester_id);
  try {
    await $api('/setting/upload-restore', {
      method: 'POST',
      body: formData,
      onUploadProgress: (progressEvent) => {
        progress.value = Math.round(
          (progressEvent.loaded * 100) / progressEvent.total
        );
      },
    })
  } catch (error) {
    errors.value.zip_file = error?.data?.errors?.zip_file ?? ['Gagal mengunggah berkas backup.'];
    console.error(error);
  } finally {
    form.value.zip_file = null
    uploading.value = false
    await fetchData();
  }
}
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const notif = ref({
  color: '',
  title: '',
  text: '',
})
const loadings = ref([])
// Unduh lewat API (wajib login Admin) — dulu tautan langsung /downloads/backup/... terbuka tanpa login.
const loadingUnduh = ref([])
const unduhBackup = async (file) => {
  const nama = file.split('/').pop()
  loadingUnduh.value[file] = true
  try {
    const res = await $api.raw(`/setting/unduh-backup/${encodeURIComponent(nama)}`, {
      query: { semester_id: $semester.semester_id },
      responseType: 'blob',
    })
    const tautan = document.createElement('a')
    tautan.href = URL.createObjectURL(res._data)
    tautan.download = nama
    tautan.click()
    setTimeout(() => URL.revokeObjectURL(tautan.href), 10000)
  } catch (error) {
    notif.value = { color: 'error', title: 'Gagal!', text: 'Berkas backup gagal diunduh.' }
    isNotifVisible.value = true
    isConfirmDialogVisible.value = true
  } finally {
    loadingUnduh.value[file] = false
  }
}
const loadingRestore = ref([])
const fileToRestore = ref()
const isRestoreConfirmVisible = ref(false)
const inspectingRestore = ref(false)
const inspectError = ref(null)
const inspectedType = ref('full_sql')
const inspectedSemesters = ref([])
const restoreMode = ref('full')
const selectedRestoreSemesters = ref([])
const restoreBackup = async (file) => {
  fileToRestore.value = file
  inspectError.value = null
  inspectedSemesters.value = []
  selectedRestoreSemesters.value = []
  restoreMode.value = 'full'
  isRestoreConfirmVisible.value = true
  inspectingRestore.value = true
  try {
    const res = await $api('/setting/inspect-backup', {
      method: 'POST',
      body: {
        zip_file: file,
        semester_id: $semester.semester_id,
      },
    })
    inspectedType.value = res?.type ?? 'full_sql'
    inspectedSemesters.value = res?.semesters ?? []
    if (inspectedType.value === 'semester_bundle') {
      restoreMode.value = 'semester'
      selectedRestoreSemesters.value = inspectedSemesters.value.map(s => s.semester_id)
    } else if (inspectedSemesters.value.length) {
      selectedRestoreSemesters.value = [inspectedSemesters.value[0].semester_id]
    }
  } catch (error) {
    inspectError.value = error?.data?.message ?? 'Gagal membaca isi berkas backup.'
  } finally {
    inspectingRestore.value = false
  }
}
const confirmRestore = async () => {
  if (!fileToRestore.value) return
  if (restoreMode.value === 'semester' && !selectedRestoreSemesters.value.length) return
  const target = fileToRestore.value
  loadingRestore.value[target] = true
  try {
    const res = await $api('/setting/proses-restore', {
      method: 'POST',
      body: {
        zip_file: target,
        mode: restoreMode.value,
        semester_ids: restoreMode.value === 'semester' ? selectedRestoreSemesters.value : [],
        semester_id: $semester.semester_id,
      },
    })
    notif.value = {
      color: res?.color ?? 'success',
      title: res?.title ?? 'Berhasil!',
      text: res?.text ?? 'Database berhasil di-restore.',
    }
  } catch (error) {
    notif.value = {
      color: error?.data?.color ?? 'error',
      title: error?.data?.title ?? 'Gagal!',
      text: error?.data?.text ?? 'Proses restore database gagal.',
    }
  } finally {
    loadingRestore.value[target] = false
    isRestoreConfirmVisible.value = false
    isNotifVisible.value = true
    isConfirmDialogVisible.value = true
    await fetchData()
  }
}
const fileToDelete = ref()
const hapusFile = async (file) => {
  fileToDelete.value = file
  isConfirmDialogVisible.value = true
}
const confirmDialog = async () => {
  loadings.value[fileToDelete.value] = true
  await $api('/setting/hapus-file', {
    method: 'POST',
    body: {
      zip_file: fileToDelete.value,
      semester_id: $semester.semester_id,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      loadings.value[fileToDelete.value] = false
      notif.value = getData
      isNotifVisible.value = true
    }
  })
}
const confirmClose = async () => {
  isNotifVisible.value = false
  setTimeout(() => {
    notif.value = {
      color: '',
      title: '',
      text: '',
    }
  }, 300)
  await fetchData();
}
</script>
<template>
  <section>
    <VCard class="mb-6">
      <VCardItem class="pb-6">
        <VCardTitle>Backup Database</VCardTitle>
        <template #append>
          <div class="d-flex flex-wrap gap-2">
            <VBtn prepend-icon="tabler-database" @click="prosesBackup" :loading="btnLoading" :disabled="btnLoading">
              Backup Penuh
            </VBtn>
            <VBtn color="info" variant="tonal" prepend-icon="tabler-calendar-stats"
              @click="openSemesterBackupDialog" :disabled="btnLoading || !availableSemesters.length">
              Backup Per Semester
            </VBtn>
          </div>
        </template>
      </VCardItem>
      <template v-if="loadingBody">
        <VDivider />
        <VCardText class="text-center">
          <VProgressCircular :size="60" indeterminate color="error" />
        </VCardText>
      </template>
      <template v-else>
        <template v-if="data">
          <VCardText>
            <VAlert :color="data.exitCode ? 'error' : 'success'" variant="tonal">
              <h2 class="mt-4 mb-4">{{ data.message }}</h2>
              <ul>
                <li v-for="output in data.output">
                  {{ output }}
                </li>
              </ul>
            </VAlert>
          </VCardText>
        </template>
        <VTable class="text-no-wrap">
          <thead>
            <tr>
              <th>Waktu Backup</th>
              <th>Tipe</th>
              <th>Ukuran Berkas</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <template v-if="listBackup.length">
              <tr v-for="item in listBackup" :key="item.fileName">
                <td>{{ item.fileDate }}</td>
                <td>
                  <VChip size="small" :color="item.archiveType === 'semester_bundle' ? 'info' : 'primary'" variant="tonal">
                    {{ item.archiveType === 'semester_bundle' ? 'Per Semester' : 'Full DB' }}
                  </VChip>
                  <div v-if="item.semesters?.length" class="text-caption text-medium-emphasis mt-1">
                    Semester: {{ item.semesters.join(', ') }}
                  </div>
                </td>
                <td>{{ item.fileSize }} MB</td>
                <td class="text-center">
                  <VBtn size="small" color="warning" class="me-2" :loading="loadingRestore[item.fileName]"
                    :disabled="loadingRestore[item.fileName]" @click="restoreBackup(item.fileName)">
                    <VIcon start icon="tabler-restore" />
                    Restore
                  </VBtn>
                  <VBtn size="small" color="success" class="me-2" :loading="loadingUnduh[item.fileName]"
                    :disabled="loadingUnduh[item.fileName]" @click="unduhBackup(item.fileName)">
                    <VIcon start icon="tabler-download" />
                    Unduh
                  </VBtn>
                  <VBtn size="small" color="error" @click="hapusFile(item.fileName)" :loading="loadings[item.fileName]"
                    :disabled="loadings[item.fileName]">
                    <VIcon start icon="tabler-trash" />
                    Hapus
                  </VBtn>
                </td>
              </tr>
            </template>
            <template v-else>
              <tr>
                <td class="text-center" colspan="4">Tidak ada data untuk ditampilkan</td>
              </tr>
            </template>
          </tbody>
        </VTable>
      </template>
      <template v-if="listBackup.length">
        <VCardText>
          <p>Proses restore database</p>
          <ol style="margin: 0 20px 0px;">
            <li>Buka cmd/ssh</li>
            <li>Jalankan:
              <ul style="margin: 0 15px 0px;">
                <li><code>cd {{ basePath }}</code>[Enter]</li>
                <li><code>php artisan app:restore</code>[Enter]</li>
                <li>Jika ada notifikasi
                  <code>Proceed to restore "{{ folder }}/nama-file-database.zip" using the "{{ db.driver }}" database
                  connection. (Database: nama-database, Host: {{ db.host }}, username:
                  {{ db.username }}): (yes/no) [<span class="text-warning">yes</span>]</code>, tekan
                  tombol Enter
                </li>
                <li>Tunggu sampai proses restore database selesai.</li>
              </ul>
            </li>
          </ol>
        </VCardText>
      </template>
    </VCard>
    <VCard class="mb-6">
      <VCardItem class="pb-6">
        <VCardTitle>Restore Database</VCardTitle>
      </VCardItem>
      <VDivider />
      <template v-if="loadingBody">
        <VDivider />
        <VCardText class="text-center">
          <VProgressCircular :size="60" indeterminate color="error" />
        </VCardText>
      </template>
      <VCardText>
        <VFileInput v-model="form.zip_file" :error-messages="errors.zip_file" accept=".zip"
          label="Unggah Berkas Database (.zip)" @update:model-value="uploadFile" />
        <v-progress-linear v-if="uploading" :value="progress" color="primary" height="25" class="mt-4">
          {{ progress }}%
        </v-progress-linear>
      </VCardText>
    </VCard>
    <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isNotifVisible"
      confirmation-question="Apakah Anda yakin?" confirmation-text="Tindakan ini tidak dapat dikembalikan!"
      :confirm-color="notif.color" :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDialog"
      @close="confirmClose" />
    <VDialog v-model="isSemesterBackupVisible" max-width="540">
      <VCard title="Backup Per Semester">
        <VCardText>
          <p class="text-body-2 text-medium-emphasis mb-3">
            Pilih satu atau beberapa semester untuk dibackup ke dalam paket ringan khusus per-semester.
          </p>
          <VCheckbox v-for="sem in availableSemesters" :key="sem.semester_id" v-model="selectedBackupSemesters"
            :value="sem.semester_id" hide-details class="mb-1">
            <template #label>
              <span><strong>{{ sem.nama }}</strong> ({{ sem.semester_id }}) — {{ sem.rombel_count }} rombel, {{ sem.nilai_count }} nilai</span>
            </template>
          </VCheckbox>
        </VCardText>
        <VCardActions class="justify-end pa-4">
          <VBtn variant="tonal" color="secondary" @click="isSemesterBackupVisible = false" :disabled="btnLoading">
            Batal
          </VBtn>
          <VBtn color="info" :loading="btnLoading" :disabled="btnLoading || !selectedBackupSemesters.length"
            @click="confirmSemesterBackup">
            Buat Backup Semester
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
    <VDialog v-model="isRestoreConfirmVisible" max-width="600" persistent>
      <VCard title="Restore Database">
        <VCardText>
          <div v-if="inspectingRestore" class="text-center py-6">
            <VProgressCircular indeterminate color="warning" class="mb-3" />
            <div class="text-body-2">Memeriksa isi berkas backup & daftar semester...</div>
          </div>
          <template v-else>
            <VAlert v-if="inspectError" type="warning" variant="tonal" class="mb-4">
              {{ inspectError }}
            </VAlert>
            <div v-if="inspectedType === 'full_sql'" class="mb-4">
              <div class="text-subtitle-2 mb-2">Mode Restore</div>
              <VRadioGroup v-model="restoreMode" inline hide-details>
                <VRadio label="Restore Seluruh Database" value="full" />
                <VRadio label="Restore Semester Terpilih Saja" value="semester" />
              </VRadioGroup>
            </div>
            <VAlert v-else type="info" variant="tonal" class="mb-4">
              Berkas ini adalah <strong>Paket Backup Per-Semester</strong>. Hanya semester yang dipilih di bawah yang akan dipulihkan.
            </VAlert>
            <div v-if="restoreMode === 'semester'">
              <div class="text-subtitle-2 mb-2">Pilih Semester yang Akan Di-restore</div>
              <VAlert v-if="!inspectedSemesters.length" type="warning" variant="tonal" class="mb-3">
                Tidak ditemukan data semester di dalam berkas backup ini.
              </VAlert>
              <VCheckbox v-for="sem in inspectedSemesters" :key="sem.semester_id" v-model="selectedRestoreSemesters"
                :value="sem.semester_id" hide-details class="mb-1">
                <template #label>
                  <span><strong>{{ sem.nama }}</strong> ({{ sem.semester_id }}) — {{ sem.rombel_count }} rombel, {{ sem.nilai_count }} nilai</span>
                </template>
              </VCheckbox>
              <VAlert type="success" variant="tonal" class="mt-4">
                Hanya data transaksi semester terpilih yang diganti. Semester lain, akun pengguna aktif, dan pengaturan global (seperti Belajar.id) tetap aman.
              </VAlert>
            </div>
            <VAlert v-else type="warning" variant="tonal">
              Seluruh database saat ini akan diganti dengan isi berkas backup. Backup darurat pra-restore dibuat otomatis dan rollback dilakukan bila gagal.
            </VAlert>
          </template>
        </VCardText>
        <VCardActions class="justify-end pa-4">
          <VBtn variant="tonal" color="secondary" @click="isRestoreConfirmVisible = false"
            :disabled="loadingRestore[fileToRestore]">
            Batal
          </VBtn>
          <VBtn color="warning" :loading="loadingRestore[fileToRestore]"
            :disabled="inspectingRestore || loadingRestore[fileToRestore] || (restoreMode === 'semester' && !selectedRestoreSemesters.length)"
            @click="confirmRestore">
            Jalankan Restore
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </section>
</template>
