<script setup>
definePage({
  meta: {
    action: 'read',
    subject: 'Administrator',
    title: 'Data Pengguna',
  },
})

const options = ref({
  page: 1,
  itemsPerPage: 10,
  searchQuery: '',
  selectedRole: null,
  sortby: 'name',
  sortbydesc: 'ASC',
});
// Headers
const headers = [
  {
    title: 'Pengguna',
    key: 'name',
    nowrap: true,
  },
  {
    title: 'Jenis Pengguna',
    key: 'roles',
    sortable: false,
  },
  {
    title: 'Terakhir Login',
    key: 'login_terakhir',
    sortable: false,
  },
  {
    title: 'password',
    key: 'password',
    sortable: false,
  },
  {
    title: 'Aksi',
    key: 'actions',
    align: 'center',
    sortable: false,
    nowrap: true,
  },
]
const users = ref([])
const totalUsers = ref(0)
const roles = ref([])
const loadingTable = ref(false)
onMounted(async () => {
  await fetchData();
});
// Dulu watch(options, {deep}) → fetch tiap ketikan + fetch ganda saat page direset. Kini pencarian ditunda
// 400 ms; ganti cari/jenis pengguna kembali ke halaman 1 dengan SATU permintaan.
const keHalamanPertama = () => {
  if (options.value.page !== 1) options.value.page = 1 // watcher halaman yang memuat ulang
  else fetchData()
}
let tundaCari = null
watch(() => options.value.searchQuery, () => {
  clearTimeout(tundaCari)
  tundaCari = setTimeout(keHalamanPertama, 400)
})
watch(() => options.value.selectedRole, keHalamanPertama)
watch(
  () => [options.value.page, options.value.itemsPerPage, options.value.sortby, options.value.sortbydesc],
  () => fetchData()
)
const updateSortBy = (val) => {
  options.value.sortby = val[0]?.key
  options.value.sortbydesc = val[0]?.order
}
let nomorPermintaan = 0
const fetchData = async () => {
  const nomor = ++nomorPermintaan // jawaban permintaan lama (ketikan sebelumnya) diabaikan
  loadingTable.value = true;
  try {
    const response = await useApi(createUrl('/setting/users', {
      query: {
        q: options.value.searchQuery,
        page: options.value.page,
        per_page: options.value.itemsPerPage,
        periode_aktif: $semester.nama,
        sekolah_id: $user.sekolah_id,
        role_id: options.value.selectedRole,
        sortby: options.value.sortby,
        sortbydesc: options.value.sortbydesc,
      },
    }));
    if (nomor !== nomorPermintaan) return
    let getData = response.data
    users.value = getData.value.data.data
    totalUsers.value = getData.value.data.total
    roles.value = getData.value.roles
  } catch (error) {
    console.error(error);
  } finally {
    if (nomor === nomorPermintaan) loadingTable.value = false;
  }
}
const selectedRoles = ref([])
const allRoles = (roles) => {
  var names = roles.map((a) => a.display_name);
  return names.join(", ")
}
const loading = ref(false)
const generateUserDialog = ref(false)
const dialogValue = ref()
const generateTitle = ref()
const generateUser = async (val) => {
  dialogValue.value = val
  if (val == 'new') {
    generateTitle.value = 'Generate Pengguna'
  } else {
    generateTitle.value = 'Unduh Pengguna'
  }
  generateUserDialog.value = true
}
const confirmGenerate = async (val) => {
  if (dialogValue.value == 'new') {
    loading.value = true
    await $api('/setting/generate-pengguna', {
      method: 'POST',
      body: {
        aksi: val,
        semester_id: $semester.semester_id,
        sekolah_id: $user.sekolah_id,
        periode_aktif: $semester.nama,
      },
      onResponse({ request, response, options }) {
        let getData = response._data
        loading.value = false
        generateUserDialog.value = false
        notif.value.color = getData.color
        notif.value.title = getData.title
        notif.value.text = getData.text
        isAlertDialogVisible.value = true
      }
    })
  } else {
    generateUserDialog.value = false
    window.open(`/downloads/pengguna/${val}/${$user.sekolah_id}/${$semester.semester_id}`, `_blank`);
  }
}
// Satu password default untuk semua akun PTK (guru/TU) — akun admin yang sedang login tidak ikut diubah.
const dialogPasswordPtk = ref(false)
const passwordPtk = ref('')
const lihatPasswordPtk = ref(false)
const loadingPasswordPtk = ref(false)
const bukaPasswordPtk = () => {
  passwordPtk.value = ''
  lihatPasswordPtk.value = true
  dialogPasswordPtk.value = true
}
const simpanPasswordPtk = async () => {
  if (!passwordPtk.value || loadingPasswordPtk.value) return
  loadingPasswordPtk.value = true
  await $api('/setting/password-ptk', {
    method: 'POST',
    body: {
      password: passwordPtk.value,
      semester_id: $semester.semester_id,
    },
    onResponse({ response }) {
      const res = response._data
      loadingPasswordPtk.value = false
      dialogPasswordPtk.value = false
      notif.value = {
        color: res?.color ?? 'error',
        title: res?.title ?? 'Gagal!',
        text: res?.text ?? 'Password default gagal diterapkan.',
      }
      isAlertDialogVisible.value = true
    },
  }).catch(() => { loadingPasswordPtk.value = false })
}
const loadings = ref([])
const isDialogVisible = ref(false)
const isConfirmDialogVisible = ref(false)
const isNotifVisible = ref(false)
const dialogTitle = ref()
const dialogBody = ref({
  userId: null,
  nama: null,
  email: null,
  emailBelajar: '',
  passwordBawaan: false,
  defaultPassword: null,
  lastLogin: null,
})
const permissions = ref([])
const availableRoles = ref([])
const detilUser = async (user_id) => {
  loadings.value[user_id] = true
  await $api('/setting/detil-user', {
    method: 'POST',
    body: {
      user_id: user_id,
      periode_aktif: $semester.nama,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      loadings.value[user_id] = false
      dialogTitle.value = `Detil ${getData.user.name}`
      dialogBody.value.userId = getData.user.user_id
      dialogBody.value.nama = getData.user.name
      dialogBody.value.email = getData.user.email
      dialogBody.value.emailBelajar = getData.user.email_belajar || ''
      dialogBody.value.passwordBawaan = getData.user.password_bawaan
      dialogBody.value.defaultPassword = getData.user.default_password
      dialogBody.value.lastLogin = getData.user.login_terakhir
      availableRoles.value = getData.roles
      isDialogVisible.value = true
      permissions.value = getData.permission
    }
  })
}
const filterRole = (roles, role_id) => {
  let filteredRoles = roles.filter((role) => {
    return role.id === role_id
  });
  if (filteredRoles.length) {
    return filteredRoles[0].display_name
  } else {
    return '-'
  }
}
const getRoleName = (roles, role_id) => {
  let filteredRoles = roles.filter((role) => {
    return role.id === role_id
  });
  if (filteredRoles.length) {
    return filteredRoles[0].name
  } else {
    return '-'
  }
}
const loadHapus = ref([])
const idLoading = ref()
const aksesDelete = ref({
  user_id: null,
  role: null,
  periode_aktif: null,
})
const form = ref({
  aksi: null,
  user_id: null,
  role: null,
  periode_aktif: null,
})
const loadingEmailBelajar = ref(false)
const saveEmailBelajar = async () => {
  loadingEmailBelajar.value = true
  try {
    await $api('/setting/update-user', {
      method: 'POST',
      body: {
        aksi: 'update-email-belajar',
        user_id: dialogBody.value.userId,
        email_belajar: dialogBody.value.emailBelajar || null,
      },
      onResponse({ response }) {
        let getData = response._data
        if (response.ok) {
          notif.value.color = getData.color
          notif.value.title = getData.title
          notif.value.text = getData.text
          isAlertDialogVisible.value = true
        } else {
          notif.value.color = 'error'
          notif.value.title = 'Gagal!'
          notif.value.text = getData?.errors?.email_belajar?.[0] || getData?.message || 'Gagal memperbarui email belajar.id.'
          isAlertDialogVisible.value = true
        }
      },
    })
  } finally {
    loadingEmailBelajar.value = false
  }
}
const resetPassword = () => {
  isConfirmDialogVisible.value = true
  form.value = {
    aksi: 'reset-password',
    user_id: dialogBody.value.userId,
    role: null,
    periode_aktif: null,
  }
}
const hapusAkses = (role, periode_aktif) => {
  idLoading.value = `${role}-${periode_aktif}`
  loadHapus.value[idLoading.value] = true
  isConfirmDialogVisible.value = true
  form.value = {
    aksi: 'hapus-akses',
    user_id: dialogBody.value.userId,
    role: role,
    periode_aktif: periode_aktif,
  }
}
const notif = ref({
  color: null,
  title: null,
  text: null,
})
const role_guru = [7, 8, 9];
const confirmDelete = async (val) => {
  if (val) {
    await $api('/setting/update-user', {
      method: 'POST',
      body: form.value,
      onResponse({ request, response, options }) {
        let getData = response._data
        notif.value = getData
        isNotifVisible.value = true
      }
    })
  }
  loadHapus.value[idLoading.value] = false
}
const isAlertDialogVisible = ref(false)
const onsubmit = async () => {
  await $api('/setting/update-akses', {
    method: 'POST',
    body: {
      user_id: dialogBody.value.userId,
      akses: selectedRoles.value,
      periode_aktif: $semester.nama,
    },
    onResponse({ request, response, options }) {
      let getData = response._data
      notif.value.color = getData.color
      notif.value.title = getData.title
      notif.value.text = getData.text
      isAlertDialogVisible.value = true
    }
  })
}
const confirmDialog = () => {
  isDialogVisible.value = false
  selectedRoles.value = []
  isNotifVisible.value = false
  setTimeout(() => {
    notif.value = {
      color: '',
      title: '',
      text: '',
    }
  }, 300)
  fetchData()
}
const confirmClose = async () => {
  await detilUser(dialogBody.value.userId)
}
// Masuk sebagai guru: sesi admin disimpan di localStorage "adminAsal" → tombol "Kembali ke Admin" di menu profil
const loadingMasuk = ref([])
const dialogMasuk = ref(false)
const targetMasuk = ref(null)
const tanyaMasuk = (item) => {
  targetMasuk.value = item
  dialogMasuk.value = true
}
const masukSebagai = async () => {
  const item = targetMasuk.value
  dialogMasuk.value = false
  loadingMasuk.value[item.user_id] = true
  await $api('/setting/login-sebagai', {
    method: 'POST',
    body: {
      user_id: item.user_id,
      semester_id: $semester.semester_id,
    },
    onResponse({ response }) {
      const res = response._data
      if (!response.ok || !res?.accessToken) {
        loadingMasuk.value[item.user_id] = false
        notif.value = { color: 'error', title: 'Gagal!', text: res?.text ?? 'Gagal masuk sebagai pengguna ini.' }
        isAlertDialogVisible.value = true
        return
      }
      // localStorage, bukan cookie: gabungan sesi admin bisa melewati batas 4 KB per cookie
      if (!localStorage.getItem('adminAsal')) {
        localStorage.setItem('adminAsal', JSON.stringify({
          accessToken: useCookie('accessToken').value,
          userData: useCookie('userData').value,
          userAbilityRules: useCookie('userAbilityRules').value,
          sekolah: useCookie('sekolah').value,
          semester: useCookie('semester').value,
          roles: useCookie('roles').value,
          profilePhotoPath: useCookie('profilePhotoPath').value,
        }))
      }
      useCookie('userAbilityRules').value = res.userAbility
      useCookie('userData').value = res.userData
      useCookie('accessToken').value = res.accessToken
      useCookie('sekolah').value = res.sekolah
      useCookie('semester').value = res.semester
      useCookie('roles').value = res.roles
      useCookie('profilePhotoPath').value = res.userData.profile_photo_path
      // muat ulang penuh: $user/$semester/$roles dibaca dari cookie saat aplikasi dimuat
      setTimeout(() => window.location.replace('/'), 100)
    },
  })
}
</script>

<template>
  <section>
    <!-- 👉 Widgets -->
    <VCard class="mb-6">
      <VCardItem class="pb-4">
        <VCardTitle>Akses Pengguna</VCardTitle>
        <template #append>
          <VBtn prepend-icon="tabler-file-type-xls" @click="generateUser('unduh')" color="success">
            Unduh Pengguna
          </VBtn>
        </template>
      </VCardItem>
      <VDivider />
      <VCardText class="d-flex flex-wrap gap-4">
        <div class="me-3 d-flex gap-3">
          <AppSelect v-model="options.itemsPerPage" :items="[
            { value: 10, title: '10' },
            { value: 25, title: '25' },
            { value: 50, title: '50' },
            { value: 100, title: '100' },
          ]" style="inline-size: 6.25rem;" />
        </div>
        <VSpacer />

        <div class="app-user-search-filter d-flex align-center flex-wrap gap-4">
          <div style="inline-size: 15.625rem;">
            <AppTextField v-model="options.searchQuery" placeholder="Cari Data" />
          </div>
          <AppSelect v-model="options.selectedRole" placeholder="Filter Hak Akses" :items="roles" clearable
            clear-icon="tabler-x" style="inline-size: 15rem;" item-title="display_name" item-value="name" />
          <VBtn prepend-icon="tabler-bolt" @click="generateUser('new')">
            Atur Ulang
          </VBtn>
          <VBtn prepend-icon="tabler-key" color="warning" @click="bukaPasswordPtk">
            Password Default PTK
          </VBtn>
        </div>
      </VCardText>

      <VDivider />

      <!-- SECTION datatable -->
      <VDataTableServer :items="users" :server-items-length="totalUsers" :headers="headers" :options="options"
        :loading="loadingTable" loading-text="Loading..." @update:sortBy="updateSortBy">
        <template #item.name="{ item }">
          <div class="d-flex align-center gap-x-4">
            <VAvatar size="34" :variant="!item.profile_photo_path ? 'tonal' : undefined"
              :color="!item.profile_photo_path ? 'success' : undefined">
              <VImg :src="item.profile_photo_path" />
            </VAvatar>
            <div class="d-flex flex-column">
              <h6 class="text-base">{{ item.name }}</h6>
              <div class="text-sm">
                {{ item.email }}
              </div>
            </div>
          </div>
        </template>
        <template #item.roles="{ item }">
          {{ allRoles(item.roles) }}
        </template>
        <template #item.password="{ item }">
          <template v-if="item.password_bawaan">
            {{ item.default_password }}
          </template>
          <template v-else>
            <VChip size="x-small" color="error">
              Custom
            </VChip>
          </template>
        </template>
        <!-- Actions -->
        <template #item.actions="{ item }">
          <div class="d-flex gap-2 justify-center">
            <VBtn :loading="loadings[item.user_id]" :disabled="loadings[item.user_id]" color="warning" icon="tabler-eye"
              @click="detilUser(item.user_id)" />
            <VBtn v-if="item.guru_id" :loading="loadingMasuk[item.user_id]" :disabled="loadingMasuk[item.user_id]"
              color="primary" icon @click="tanyaMasuk(item)">
              <VIcon icon="tabler-login-2" />
              <VTooltip activator="parent" location="top">Masuk sebagai {{ item.name }}</VTooltip>
            </VBtn>
          </div>
        </template>

        <!-- pagination -->
        <template #bottom>
          <TablePagination v-model:page="options.page" :items-per-page="options.itemsPerPage"
            :total-items="totalUsers" />
        </template>
      </VDataTableServer>
      <!-- SECTION -->
    </VCard>
    <VDialog v-model="isDialogVisible" width="800">
      <DialogCloseBtn @click="isDialogVisible = !isDialogVisible" />
      <VCard style="position: relative;">
        <VCardItem class="pb-5">
          <VCardTitle>{{ dialogTitle }}</VCardTitle>
        </VCardItem>
        <VDivider />
        <VTable class="text-no-wrap">
          <tbody>
            <tr>
              <td>Nama</td>
              <td>{{ dialogBody.nama }}</td>
            </tr>
            <tr>
              <td>Email</td>
              <td>{{ dialogBody.email }}</td>
            </tr>
            <tr>
              <td>Email belajar.id</td>
              <td>
                <div class="d-flex align-center gap-2 py-1">
                  <AppTextField v-model="dialogBody.emailBelajar" density="compact"
                    placeholder="contoh@guru.smk.belajar.id" hide-details style="min-width: 240px;" />
                  <VBtn size="small" color="primary" :loading="loadingEmailBelajar" @click="saveEmailBelajar">
                    Simpan Email
                  </VBtn>
                </div>
              </td>
            </tr>
            <tr>
              <td>Password</td>
              <td>
                <template v-if="dialogBody.passwordBawaan">
                  {{ dialogBody.defaultPassword }}
                </template>
                <template v-else>
                  <VChip size="x-small" color="error">
                    Custom
                  </VChip>
                </template>
              </td>
            </tr>
            <tr>
              <td>Terakhir Login</td>
              <td>{{ dialogBody.lastLogin }}</td>
            </tr>
          </tbody>
        </VTable>
        <VCardText>
          <h4>Hak Akses yang Dimiliki</h4>
        </VCardText>
        <VTable class="text-no-wrap">
          <thead>
            <tr>
              <th>Tahun Pelajaran</th>
              <th>Hak Akses</th>
              <th class="text-center">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="(permission, index) in permissions" :key="index">
              <td>{{ permission.name }}</td>
              <td>{{ filterRole(roles, permission.pivot.role_id) }}</td>
              <td class="text-center">
                <VBtn :loading="loadHapus[`${filterRole(roles, permission.pivot.role_id)}-${permission.name}`]"
                  :disabled="loadHapus[`${filterRole(roles, permission.pivot.role_id)}-${permission.name}`]"
                  color="error" icon="tabler-trash"
                  @click="hapusAkses(getRoleName(roles, permission.pivot.role_id), permission.name)"
                  v-if="role_guru.includes(permission.pivot.role_id)" />
              </td>
            </tr>
          </tbody>
        </VTable>
        <template v-if="availableRoles.length">
          <VCardText>
            <h4>Tambah Hak Akses di Tahun Pelajaran {{ $semester.nama }}</h4>
            <VCheckbox v-for="role in availableRoles" :key="role" v-model="selectedRoles" :label="role.text"
              :value="role.value" />
          </VCardText>
        </template>
        <VDivider />
        <VCardText class="d-flex justify-end flex-wrap gap-3">
          <VBtn color="error" @click="resetPassword" v-if="!dialogBody.passwordBawaan">
            Reset Password
          </VBtn>
          <VSpacer />
          <VBtn @click="onsubmit">
            Simpan
          </VBtn>
        </VCardText>
      </VCard>
    </VDialog>
    <ConfirmDialog v-model:isDialogVisible="isConfirmDialogVisible" v-model:isNotifVisible="isNotifVisible"
      confirmation-question="Apakah Anda yakin?" confirmation-text="Tindakan ini tidak dapat dikembalikan!"
      :confirm-color="notif.color" :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDelete"
      @close="confirmClose" />
    <AlertDialog v-model:isDialogVisible="isAlertDialogVisible" :confirm-color="notif.color"
      :confirm-title="notif.title" :confirm-msg="notif.text" @confirm="confirmDialog" />
    <VDialog max-width="500" v-model="dialogMasuk">
      <VCard class="text-center px-10 py-6">
        <VCardText>
          <VBtn icon variant="outlined" color="primary" class="my-4"
            style=" block-size: 88px;inline-size: 88px; pointer-events: none;">
            <VIcon icon="tabler-login-2" size="40" />
          </VBtn>
          <h6 class="text-lg font-weight-medium">Masuk sebagai {{ targetMasuk?.name }}?</h6>
          <p class="mt-2">Anda akan melihat e-Rapor sebagai guru ini. Untuk kembali, buka menu profil (pojok kanan atas)
            lalu klik <strong>Kembali ke Admin</strong>.</p>
        </VCardText>
        <VCardText class="d-flex align-center justify-center gap-2">
          <VBtn variant="elevated" color="primary" @click="masukSebagai">Masuk</VBtn>
          <VBtn color="secondary" variant="tonal" @click="dialogMasuk = false">Batal</VBtn>
        </VCardText>
      </VCard>
    </VDialog>
    <VDialog max-width="500" v-model="dialogPasswordPtk" :persistent="loadingPasswordPtk">
      <VCard class="px-6 py-4">
        <VCardItem class="pb-2">
          <VCardTitle>Password Default PTK</VCardTitle>
        </VCardItem>
        <VCardText>
          <p class="mb-4">
            Password ini akan diterapkan ke <strong>semua akun PTK</strong> (guru &amp; TU) tahun pelajaran
            {{ $semester.nama }}. Password lama mereka diganti, termasuk yang sudah diubah sendiri (Custom).
            Akun Anda sendiri tidak ikut diubah.
          </p>
          <AppTextField v-model="passwordPtk" label="Password Default" placeholder="Minimal 6 karakter, tanpa spasi"
            autofocus :type="lihatPasswordPtk ? 'text' : 'password'"
            :append-inner-icon="lihatPasswordPtk ? 'tabler-eye-off' : 'tabler-eye'"
            @click:append-inner="lihatPasswordPtk = !lihatPasswordPtk" @keyup.enter="simpanPasswordPtk" />
        </VCardText>
        <VCardText class="d-flex justify-end gap-2">
          <VBtn color="secondary" variant="tonal" :disabled="loadingPasswordPtk" @click="dialogPasswordPtk = false">
            Batal
          </VBtn>
          <VBtn color="warning" :loading="loadingPasswordPtk"
            :disabled="loadingPasswordPtk || passwordPtk.length < 6 || /\s/.test(passwordPtk)" @click="simpanPasswordPtk">
            Simpan &amp; Terapkan
          </VBtn>
        </VCardText>
      </VCard>
    </VDialog>
    <VDialog max-width="500" v-model="generateUserDialog">
      <VCard class="text-center px-10 py-6">
        <VCardText>
          <VBtn icon variant="outlined" color="warning" class="my-4"
            style=" block-size: 88px;inline-size: 88px; pointer-events: none;">
            <span class="text-5xl">!</span>
          </VBtn>

          <h6 class="text-lg font-weight-medium">
            {{ generateTitle }}
          </h6>
          <p>Silahkan Pilih Jenis Akun</p>
        </VCardText>

        <VCardText class="d-flex align-center justify-center gap-2">
          <VBtn variant="elevated" color="primary" @click="confirmGenerate('ptk')" :loading="loading"
            :disabled="loading">
            Akun PTK
          </VBtn>
          <VBtn variant="elevated" color="error" @click="confirmGenerate('pd')" :loading="loading" :disabled="loading">
            Akun PD
          </VBtn>
          <VBtn color="secondary" variant="tonal" @click="generateUserDialog = false" :loading="loading"
            :disabled="loading">
            Batal
          </VBtn>
        </VCardText>
      </VCard>
    </VDialog>
  </section>
</template>
