<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  isLoading: {
    type: Boolean,
    required: true,
  },
  dialogTitle: {
    type: String,
    required: true,
  },
  listData: {
    type: Array,
    required: true,
  },
  jenisRombel: {
    type: Number,
    default: 1,
  },
  // Anggota lintas kelas (Ekstrakurikuler, Prakerin) → kolom Rombel Asal walau jenisRombel tidak dikirim.
  rombelAsal: {
    type: Boolean,
    default: false,
  },
})
const updateModelValue = val => {
  emit('update:isDialogVisible', val)
  emit('close')
}
const emit = defineEmits([
  'update:isDialogVisible',
  'refresh',
  'close'
])
// Kolom Rombel = rombel reguler siswa (TTL tidak ditampilkan). Non-reguler (Matpel Pilihan, Ekskul, Prakerin) berjudul "Rombel Asal".
const isReguler = computed(() => !props.rombelAsal && props.jenisRombel === 1)
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const notif = ref({
  color: '',
  title: '',
  text: '',
})
const loadings = ref([])
const anggotaRombelId = ref()
const deleteData = ref()
const terpilih = ref([])
const idRombel = item => item.anggota_akt_pd ? null : item.anggota_rombel?.anggota_rombel_id
const bisaDicentang = computed(() => props.listData.map(idRombel).filter(Boolean))
const semuaTerpilih = computed(() => bisaDicentang.value.length > 0 && terpilih.value.length === bisaDicentang.value.length)
const sebagianTerpilih = computed(() => terpilih.value.length > 0 && !semuaTerpilih.value)
const pilihSemua = val => {
  terpilih.value = val ? [...bisaDicentang.value] : []
}
watch(() => props.listData, () => {
  terpilih.value = []
})
const pertanyaan = computed(() => Array.isArray(anggotaRombelId.value)
  ? `Keluarkan ${anggotaRombelId.value.length} siswa terpilih dari rombel ini?`
  : 'Apakah Anda yakin?')
const penjelasanKeluar = computed(() => deleteData.value === 'prakerin'
  ? 'Siswa dikeluarkan dari aktivitas prakerin ini saja (rombel reguler-nya tetap).'
  : 'Siswa hanya dikeluarkan dari rombel ini (rombel reguler-nya tetap). Nilai di rombel ini ikut tidak tampil.')
const hapus = async (anggota_rombel_id, data) => {
  anggotaRombelId.value = anggota_rombel_id
  deleteData.value = data
  isConfirmDialogVisible.value = true
}
const hapusTerpilih = () => {
  if (!terpilih.value.length)
    return
  hapus([...terpilih.value], 'rombel')
}
const confirmDialog = async () => {
  const ids = Array.isArray(anggotaRombelId.value) ? anggotaRombelId.value : [anggotaRombelId.value]
  ids.forEach(id => loadings.value[id] = true)
  try {
    await $api('/referensi/rombongan-belajar/hapus-anggota-rombel', {
      method: 'POST',
      body: {
        anggota_rombel_id: anggotaRombelId.value,
        data: deleteData.value,
        semester_id: $semester.semester_id,
      },
      onResponse({ response }) {
        notif.value = response._data?.color ? response._data : {
          color: 'error',
          title: 'Gagal!',
          text: 'Anggota Rombel gagal dikeluarkan (kode ' + response.status + ').',
        }
        isNotifVisible.value = true
      }
    })
  } catch (error) {
    console.error(error)
  } finally {
    ids.forEach(id => loadings.value[id] = false)
  }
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
  terpilih.value = []
  emit('refresh')
}
</script>

<template>
  <VDialog :model-value="props.isDialogVisible" @update:model-value="updateModelValue" fullscreen :scrim="false"
    transition="dialog-bottom-transition">
    <VCard>
      <VToolbar color="primary" class="sticky-header">
        <VBtn icon variant="plain" @click="updateModelValue(false)">
          <VIcon color="white" icon="tabler-x" />
        </VBtn>
        <VToolbarTitle>{{ dialogTitle }}</VToolbarTitle>
        <VSpacer />
        <VToolbarItems>
          <VBtn v-if="terpilih.length" variant="text" @click="hapusTerpilih">
            <VIcon icon="tabler-trash" class="me-2"></VIcon> Keluarkan Terpilih ({{ terpilih.length }})
          </VBtn>
          <VBtn variant="text" @click="updateModelValue(false)">
            <VIcon icon="tabler-x" class="me-2"></VIcon> Tutup
          </VBtn>
        </VToolbarItems>
      </VToolbar>
      <VTable class="permission-table mb-6">
        <thead>
          <tr>
            <th class="text-center" style="inline-size: 3rem;">
              <VCheckbox :model-value="semuaTerpilih" :indeterminate="sebagianTerpilih"
                :disabled="isLoading || !bisaDicentang.length" hide-details density="compact"
                title="Pilih semua" @update:model-value="pilihSemua" />
            </th>
            <th class="text-center">No</th>
            <th>Nama</th>
            <th class="text-center">NISN</th>
            <th class="text-center">L/P</th>
            <th>{{ isReguler ? 'Rombel' : 'Rombel Asal' }}</th>
            <th>Agama</th>
            <th class="text-center">Keluarkan</th>
          </tr>
        </thead>
        <tbody>
          <template v-if="isLoading">
            <tr>
              <td class="text-center" colspan="8">
                <VProgressCircular :size="60" indeterminate color="error" class="my-10" />
              </td>
            </tr>
          </template>
          <template v-else-if="listData.length">
            <tr v-for="(item, index) in listData" :key="item.peserta_didik_id">
              <td class="text-center">
                <VCheckbox v-if="idRombel(item)" v-model="terpilih" :value="idRombel(item)" hide-details
                  density="compact" />
              </td>
              <td class="text-center">{{ index + 1 }}</td>
              <td>{{ item.nama }}</td>
              <td class="text-center">{{ item.nisn }}</td>
              <td class="text-center">{{ item.jenis_kelamin }}</td>
              <td>{{ item.kelas?.nama ?? '-' }}</td>
              <td>{{ item.agama?.nama }}</td>
              <td class="text-center">
                <template v-if="item.anggota_akt_pd">
                  <VBtn :loading="loadings[item.anggota_akt_pd.anggota_akt_pd_id]"
                    :disabled="loadings[item.anggota_akt_pd.anggota_akt_pd_id]" color="error" icon="tabler-trash"
                    @click="hapus(item.anggota_akt_pd.anggota_akt_pd_id, 'prakerin')" />
                </template>
                <template v-else>
                  <VBtn :loading="loadings[item.anggota_rombel.anggota_rombel_id]"
                    :disabled="loadings[item.anggota_rombel.anggota_rombel_id]" color="error" icon="tabler-trash"
                    @click="hapus(item.anggota_rombel.anggota_rombel_id, 'rombel')" />
                </template>
              </td>
            </tr>
          </template>
          <template v-else>
            <tr>
              <td class="text-center" colspan="8">Tidak ada untuk ditampilkan</td>
            </tr>
          </template>
        </tbody>
      </VTable>
    </VCard>
  </VDialog>
  <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isNotifVisible"
    :confirmation-question="pertanyaan"
    :confirmation-text="penjelasanKeluar"
    :confirm-color="notif.color" :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDialog"
    @close="confirmClose" />
</template>
<style lang="scss">
.permission-table {
  td {
    border-block-end: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
    padding-block: 0.5rem;

    &:not(:first-child) {
      padding-inline: 0.5rem;
    }

    .v-label {
      white-space: nowrap;
    }
  }
}

.sticky-header {
  position: sticky !important;
  top: 0;
  z-index: 1;
}
</style>
