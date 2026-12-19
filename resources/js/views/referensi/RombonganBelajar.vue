<script setup>
const props = defineProps({
    cardTitle: {
        type: String,
        required: true,
    },
    jenisRombel: {
        type: Number,
        required: true,
    },
})
const headers = [
    {
        title: 'Nama',
        key: 'nama',
        sortable: true,
        nowrap: true,
    },
    {
        title: 'Wali Kelas',
        key: 'wali_kelas',
        sortable: false,
    },
    {
        title: 'Tingkat',
        key: 'tingkat',
        align: 'center',
        sortable: true,
    },
    {
        title: 'Program/Kompetensi Keahlian',
        key: 'jurusan_sp',
        sortable: false,
    },
    {
        title: 'Kurikulum',
        key: 'kurikulum',
        sortable: false,
    },
    {
        title: 'aksi',
        key: 'aksi',
        align: 'center',
        sortable: false,
    },
]
const options = ref({
    page: 1,
    itemsPerPage: 10,
    searchQuery: '',
    selectedRole: null,
    sortby: 'tingkat',
    sortbydesc: 'ASC',
});
const loadingTable = ref(false)
const items = ref([])
const total = ref(0)
const updateSortBy = (val) => {
    options.value.sortby = val[0]?.key
    options.value.sortbydesc = val[0]?.order
}
const fetchData = async () => {
    loadingTable.value = true;
    try {
        const response = await useApi(createUrl('/referensi/rombongan-belajar', {
            query: {
                jenis_rombel: props.jenisRombel,
                sekolah_id: $user.sekolah_id,
                semester_id: $semester.semester_id,
                periode_aktif: $semester.nama,
                q: options.value.searchQuery,
                page: options.value.page,
                per_page: options.value.itemsPerPage,
                sortby: options.value.sortby,
                sortbydesc: options.value.sortbydesc,
            },
        }));
        let getData = response.data.value
        items.value = getData.data.data
        total.value = getData.data.total
    } catch (error) {
        console.error(error);
    } finally {
        loadingTable.value = false;
    }
};
onMounted(async () => {
    await fetchData();
});
watch(options, async () => {
    await fetchData();
}, { deep: true });
watch(
    () => options.value.searchQuery,
    () => {
        options.value.page = 1
    }
)
const rombonganBelajarId = ref()
const showPembelajaran = ref(false)
const showAnggota = ref(false)
const dialogTitle = ref('')
const pembelajaran = ref([])
const anggotaRombel = ref([])
const guru = ref([])
const kelompok = ref([])
const isLoading = ref(false)
const snackBarText = ref('')
const snackBarLocaltion = ref('')
const getAnggota = async (rombongan_belajar_id) => {
    isLoading.value = true
    rombonganBelajarId.value = rombongan_belajar_id
    showAnggota.value = true
    await $api('/referensi/rombongan-belajar/anggota-rombel', {
        method: 'POST',
        body: {
            rombongan_belajar_id: rombonganBelajarId.value,
        },
        onResponse({ request, response, options }) {
            let getData = response._data
            dialogTitle.value = `Anggota Rombel Kelas ${getData.rombel.nama}`
            anggotaRombel.value = getData.data
            isLoading.value = false
        }
    })
}
const emptyForm = () => ({
    pembelajaran_id: {},
    nama: {},
    guru_pengajar_id: {},
    kelompok_id: {},
    no_urut: {},
})
const form = ref(emptyForm())
const getPembelajaran = async (rombongan_belajar_id) => {
    isLoading.value = true
    rombonganBelajarId.value = rombongan_belajar_id
    showPembelajaran.value = true
    await $api('/referensi/rombongan-belajar/pembelajaran', {
        method: 'POST',
        body: {
            rombongan_belajar_id: rombonganBelajarId.value,
            sekolah_id: $sekolah.sekolah_id,
            semester_id: $semester.semester_id,
        },
        onResponse({ request, response, options }) {
            let getData = response._data
            dialogTitle.value = `Pembelajaran Kelas ${getData.rombel.nama}`
            form.value = emptyForm()
            pembelajaran.value = getData.data
            getData.data.forEach(item => {
                form.value.pembelajaran_id[item.pembelajaran_id] = item.pembelajaran_id
                form.value.nama[item.pembelajaran_id] = item.nama_mata_pelajaran
                form.value.guru_pengajar_id[item.pembelajaran_id] = item.guru_pengajar_ids ?? item.guru_pengajar_id
                form.value.kelompok_id[item.pembelajaran_id] = item.kelompok_id
                form.value.no_urut[item.pembelajaran_id] = item.no_urut
            });
            guru.value = getData.guru
            kelompok.value = getData.kelompok
            isLoading.value = false
        }
    })
}
const reFecthData = async () => {
    snackBarText.value = 'Pembelajaran berhasil dihapus'
    snackBarLocaltion.value = 'bottom'
    isSnackbarVisible.value = true
    getPembelajaran(rombonganBelajarId.value)
}
const reFecthAnggota = async () => {
    getAnggota(rombonganBelajarId.value)
}
const isSnackbarVisible = ref(false)
// Hapus rombel Matpel Pilihan (mis. rombel ganda hasil sinkron Dapodik). Server menolak bila bukan admin,
// bukan matpel pilihan, atau sudah ada nilai — pesannya tampil di dialog notifikasi.
const isConfirmDialogVisible = ref(false)
const isAlertDialogVisible = ref(false)
const notif = ref({
    color: null,
    title: null,
    text: null,
})
const deletedId = ref()
const deletedNama = ref('')
const hapus = (item) => {
    deletedId.value = item.rombongan_belajar_id
    deletedNama.value = item.nama
    isConfirmDialogVisible.value = true
}
const confirmDelete = async () => {
    try {
        await $api('/referensi/rombongan-belajar/hapus', {
            method: 'POST',
            body: {
                rombongan_belajar_id: deletedId.value,
                semester_id: $semester.semester_id,
            },
            onResponse({ response }) {
                notif.value = response._data?.color ? response._data : {
                    color: 'error',
                    title: 'Gagal!',
                    text: 'Rombel gagal dihapus (kode ' + response.status + ').',
                }
                isAlertDialogVisible.value = true
            },
        })
    } catch (error) {
        console.error(error)
    }
}
const confirmClose = async () => {
    await fetchData()
}
const savePembelajaran = async () => {
    await $api('/referensi/rombongan-belajar/simpan-pembelajaran', {
        method: 'POST',
        body: form.value,
        onResponse({ response }) {
            if (!response.ok) {
                snackBarText.value = response._data?.message || 'Pembelajaran gagal disimpan'
                isSnackbarVisible.value = true
                return
            }
            snackBarText.value = 'Pembelajaran berhasil disimpan'
            snackBarLocaltion.value = 'top'
            isSnackbarVisible.value = true
            getPembelajaran(rombonganBelajarId.value)
        }
    })
}
</script>
<template>
    <VCard>
        <VCardItem class="pb-4">
            <VCardTitle>{{ props.cardTitle }}</VCardTitle>
        </VCardItem>
        <VDivider />
        <VCardText class="d-flex flex-wrap gap-4">
            <div class="d-flex gap-2 align-center">
                <AppSelect v-model="options.itemsPerPage" :items="[
                    { value: 10, title: '10' },
                    { value: 25, title: '25' },
                    { value: 50, title: '50' },
                    { value: 100, title: '100' },
                ]" style="inline-size: 15.5rem;" />
            </div>
            <VSpacer />
            <div class="d-flex align-center flex-wrap gap-4">
                <!-- 👉 Search  -->
                <AppTextField v-model="options.searchQuery" placeholder="Cari data" style="inline-size: 15.625rem;" />
            </div>
        </VCardText>
        <VDivider />
        <VDataTableServer v-model:page="options.page" :items-per-page="options.itemsPerPage" :items-per-page-options="[
            { value: 10, title: '10' },
            { value: 20, title: '20' },
            { value: 50, title: '50' },
        ]" :items="items" :server-items-length="total" :items-length="total" :headers="headers"
            items-per-page-text="Item" :options="options" :loading="loadingTable" loading-text="Loading..."
            @update:sortBy="updateSortBy" :header-props="{ class: 'text-no-wrap' }">
            <template #item.wali_kelas="{ item }">
                <div class="d-flex align-center gap-x-4">
                    <VAvatar size="34" :variant="!item.wali_kelas.photo ? 'tonal' : undefined"
                        :color="!item.wali_kelas.photo ? 'success' : undefined">
                        <VImg :src="item.wali_kelas.photo" />
                    </VAvatar>
                    <div class="d-flex flex-column">
                        <h6 class="text-base">{{ item.wali_kelas.nama_lengkap }}</h6>
                        <div class="text-sm">
                            {{ item.wali_kelas.email }}
                        </div>
                    </div>
                </div>
            </template>
            <template #item.jurusan_sp="{ item }">
                {{ item.jurusan_sp?.nama_jurusan_sp }}
            </template>
            <template #item.kurikulum="{ item }">
                {{ item.kurikulum?.nama_kurikulum }}
            </template>
            <template #item.aksi="{ item }">
                <VBtn icon variant="text" color="medium-emphasis">
                    <VIcon icon="tabler-dots-vertical" />
                    <VMenu activator="parent">
                        <VList>
                            <VListItem @click="getAnggota(item.rombongan_belajar_id)">
                                <template #prepend>
                                    <VIcon icon="tabler-users-group" />
                                </template>
                                <VListItemTitle>Anggota Rombel</VListItemTitle>
                            </VListItem>
                            <VListItem @click="getPembelajaran(item.rombongan_belajar_id)">
                                <template #prepend>
                                    <VIcon icon="tabler-list" />
                                </template>
                                <VListItemTitle>Pembelajaran</VListItemTitle>
                            </VListItem>
                            <VListItem v-if="props.jenisRombel === 16" @click="hapus(item)">
                                <template #prepend>
                                    <VIcon icon="tabler-trash" color="error" />
                                </template>
                                <VListItemTitle class="text-error">Hapus</VListItemTitle>
                            </VListItem>
                        </VList>
                    </VMenu>
                </VBtn>
            </template>
            <!-- pagination -->
            <template #bottom>
                <TablePagination v-model:page="options.page" :items-per-page="options.itemsPerPage"
                    :total-items="total" />
            </template>
        </VDataTableServer>
        <PembelajaranDialog v-model:isDialogVisible="showPembelajaran" v-model:isLoading="isLoading"
            :dialog-title="dialogTitle" v-model:listData="pembelajaran" v-model:form="form" :list-guru="guru"
            :list-kelompok="kelompok" @save="savePembelajaran" @refresh="reFecthData" />
        <AnggotaRombelDialog v-model:isDialogVisible="showAnggota" v-model:isLoading="isLoading"
            :dialog-title="dialogTitle" v-model:listData="anggotaRombel" :jenis-rombel="props.jenisRombel"
            @refresh="reFecthAnggota" />
        <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isAlertDialogVisible"
            :confirmation-question="`Hapus rombel ${deletedNama}?`"
            confirmation-text="Rombel yang sudah memiliki nilai tidak bisa dihapus. Bila rombel ini masih ada di Dapodik, sinkron berikutnya akan memunculkannya lagi."
            :confirm-color="notif.color" :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDelete"
            @close="confirmClose" />
        <VSnackbar v-model="isSnackbarVisible" color="success" :location="snackBarLocaltion">
            {{ snackBarText }}
        </VSnackbar>
    </VCard>
</template>
<style lang="scss">
.scrollable-dialog {
    overflow: visible !important;
}
</style>
