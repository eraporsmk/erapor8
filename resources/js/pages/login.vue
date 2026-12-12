<script setup>
import { useGenerateImageVariant } from "@core/composable/useGenerateImageVariant";
import authV2LoginIllustrationBorderedDark from "@images/pages/auth-v2-login-illustration-bordered-dark.png";
import authV2LoginIllustrationBorderedLight from "@images/pages/auth-v2-login-illustration-bordered-light.png";
//import authV2LoginIllustrationDark from "@images/pages/auth-v2-login-illustration-dark.png";
//import authV2LoginIllustrationLight from "@images/pages/auth-v2-login-illustration-light.png";
import { default as authV2LoginIllustrationDark, default as authV2LoginIllustrationLight } from "@images/pages/bg_login.png";
import authV2MaskDark from "@images/pages/misc-mask-dark.png";
import authV2MaskLight from "@images/pages/misc-mask-light.png";
import { themeConfig } from "@themeConfig";
import { toast } from 'vue3-toastify';
import 'vue3-toastify/dist/index.css';
const authThemeImg = useGenerateImageVariant(
  authV2LoginIllustrationLight,
  authV2LoginIllustrationDark,
  authV2LoginIllustrationBorderedLight,
  authV2LoginIllustrationBorderedDark,
  true
);
const authThemeMask = useGenerateImageVariant(authV2MaskLight, authV2MaskDark);
definePage({
  meta: {
    layout: "blank",
    unauthenticatedOnly: true,
    title: 'Login',
  },
});
const refVForm = ref();
const form = ref({
  email: "",
  password: "",
  semester_id: "",
  remember: false,
});
const route = useRoute();
const router = useRouter();
const ability = useAbility();

const errors = ref({
  email: undefined,
  password: undefined,
});
const isPasswordVisible = ref(false);
const role = ref([])
const namaUser = ref('')
const notify = () => {
  toast(
    `<strong>Selamat Datang ${namaUser.value}</strong>
    <br>Anda telah berhasil masuk sebagai <strong>${role.value}</strong>. Sekarang Anda dapat mulai berselancar di Aplikasi e-Rapor SMK!`, {
    closeOnClick: false,
    autoClose: 5000,
    position: toast.POSITION.TOP_RIGHT,
    dangerouslyHTMLString: true,
  });
}
const loadingButton = ref(false)
const googleOAuthEnabled = ref(false)
const loadingGoogle = ref(false)
const oauthError = ref('')
const selectDialog = ref(false)
const selectToken = ref('')
const candidateAccounts = ref([])
const selectingUserId = ref(null)

const applyAuthSession = async (res) => {
  const { accessToken, userData, sekolah, semester, userAbility, roles } = res;
  namaUser.value = userData.name
  useCookie("userAbilityRules").value = userAbility;
  ability.update(userAbility);
  useCookie("userData").value = userData;
  useCookie("accessToken").value = accessToken;
  useCookie("sekolah").value = sekolah;
  useCookie("semester").value = semester;
  useCookie("roles").value = roles;
  useCookie("profilePhotoPath").value = userData.profile_photo_path;
  localStorage.removeItem('adminAsal')
  role.value = roles.join(', ')
  loadingButton.value = false
  loadingGoogle.value = false
  await nextTick(() => {
    router.replace(route.query.to ? String(route.query.to) : "/").then(() => {
      notify()
    });
  });
}

const login = async () => {
  loadingButton.value = true
  try {
    const res = await $api("/auth/login", {
      method: "POST",
      body: {
        email: form.value.email,
        password: form.value.password,
        semester_id: form.value.semester_id,
      },
      onResponseError({ response }) {
        errors.value = response._data.errors;
        loadingButton.value = false
      },
    });
    await applyAuthSession(res);
  } catch (err) {
    console.error(err);
  }
};

const loginWithGoogle = () => {
  loadingGoogle.value = true
  const sem = form.value.semester_id ? encodeURIComponent(form.value.semester_id) : ''
  window.location.href = `/auth/google/redirect?semester_id=${sem}`
};

const exchangeGoogleCode = async (code) => {
  loadingGoogle.value = true
  try {
    const res = await $api("/auth/google/exchange", {
      method: "POST",
      body: { code },
      onResponseError({ response }) {
        toast.error(response._data?.message || 'Login belajar.id gagal.')
        loadingGoogle.value = false
      },
    });
    await applyAuthSession(res);
  } catch (err) {
    console.error(err);
    loadingGoogle.value = false
  }
};

const loadCandidateAccounts = async (token) => {
  loadingGoogle.value = true
  selectToken.value = token
  try {
    const res = await $api("/auth/google/accounts", {
      method: "POST",
      body: { token },
      onResponseError({ response }) {
        oauthError.value = response._data?.message || 'Sesi pemilihan akun kedaluwarsa.'
        loadingGoogle.value = false
      },
    });
    candidateAccounts.value = res.accounts || []
    selectDialog.value = candidateAccounts.value.length > 0
    loadingGoogle.value = false
  } catch (err) {
    console.error(err);
    loadingGoogle.value = false
  }
};

const chooseCandidateAccount = async (userId) => {
  selectingUserId.value = userId
  try {
    const res = await $api("/auth/google/select", {
      method: "POST",
      body: {
        token: selectToken.value,
        user_id: userId,
      },
      onResponseError({ response }) {
        oauthError.value = response._data?.message || 'Gagal masuk ke akun yang dipilih.'
        selectDialog.value = false
        selectingUserId.value = null
      },
    });
    selectDialog.value = false
    await applyAuthSession(res);
  } catch (err) {
    console.error(err);
    selectingUserId.value = null
  }
};

const onSubmit = () => {
  refVForm.value?.validate().then(({ valid: isValid }) => {
    if (isValid) login();
  });
};
const allowRegister = ref(false)
const sekolah = ref(0)
const data_semester = ref([])
const bgLogin = ref()
onMounted(async () => {
  await fetchData();
  if (route.query.oauth_error) {
    oauthError.value = String(route.query.oauth_error);
    toast.error(oauthError.value, {
      autoClose: 6000,
      position: toast.POSITION.TOP_RIGHT,
    });
    router.replace({ query: {} });
  } else if (route.query.oauth_code) {
    const code = String(route.query.oauth_code);
    router.replace({ query: {} });
    await exchangeGoogleCode(code);
  } else if (route.query.oauth_select) {
    const token = String(route.query.oauth_select);
    router.replace({ query: {} });
    await loadCandidateAccounts(token);
  }
});
const fetchData = async () => {
  try {
    const response = await useApi(createUrl('/auth/semester'))
    let getData = response.data.value
    data_semester.value = getData.semester
    form.value.semester_id = getData.semester_id
    allowRegister.value = getData.allowRegister
    googleOAuthEnabled.value = Boolean(getData.googleOAuthEnabled)
    if (!getData.sekolah) {
      allowRegister.value = true
    }
    bgLogin.value = getData.bg_login
  } catch (error) {
    console.error(error);
  }
}
</script>

<template>
  <a href="javascript:void(0)">
    <div class="auth-logo d-flex align-center gap-x-3">
      <img :src="themeConfig.app.logo" height="24" />
      <h1 class="auth-title">
        {{ themeConfig.app.title }}
      </h1>
    </div>
  </a>

  <VRow no-gutters class="auth-wrapper bg-surface">
    <VCol md="8" class="d-none d-md-flex">
      <div class="position-relative bg-background w-100 me-0">
        <div class="d-flex align-center justify-center w-100 h-100" style="padding-inline: 6.25rem">
          <VImg max-width="613" :src="bgLogin" class="auth-illustration mt-16 mb-2" v-if="bgLogin" />
          <VImg max-width="613" :src="authThemeImg" class="auth-illustration mt-16 mb-2" v-else />
        </div>

        <img class="auth-footer-mask flip-in-rtl" :src="authThemeMask" alt="auth-footer-mask" height="280"
          width="100" />
      </div>
    </VCol>

    <VCol cols="12" md="4" class="auth-card-v2 d-flex align-center justify-center">
      <VCard flat :max-width="500" class="mt-sm-0 pa-6">
        <VCardText class="text-center">
          <h1 class="text-h2 mb-1">
            <img :src="themeConfig.app.logo" height="28" /> {{ themeConfig.app.title }}
          </h1>
          <p>Versi {{ themeConfig.app.version }}</p>
          <p class="mb-0">Silahkan login untuk dapat mengakses Aplikasi</p>
        </VCardText>
        <VCardText>
          <VAlert v-if="oauthError" type="error" variant="tonal" closable class="mb-4" @click:close="oauthError = ''">
            {{ oauthError }}
          </VAlert>
          <VForm ref="refVForm" @submit.prevent="onSubmit">
            <VRow>
              <!-- email -->
              <VCol cols="12">
                <AppTextField v-model="form.email" :error-messages="errors.email || errors.username" autofocus
                  label="Email/NUPTK/NISN" placeholder="Email/NUPTK/NISN" :rules="[requiredValidator]" />
              </VCol>

              <!-- password -->
              <VCol cols="12">
                <AppTextField v-model="form.password" :error-messages="errors.password" label="Password"
                  placeholder="············" :type="isPasswordVisible ? 'text' : 'password'" autocomplete="password"
                  :append-inner-icon="isPasswordVisible ? 'tabler-eye-off' : 'tabler-eye'"
                  @click:append-inner="isPasswordVisible = !isPasswordVisible" :rules="[requiredValidator]" />
              </VCol>
              <VCol cols="12">
                <AppSelect :items="data_semester" item-title="nama" item-value="semester_id" label="Tahun Pelajaran"
                  v-model="form.semester_id" placeholder="Select Item" />
                <div class="d-flex align-center flex-wrap justify-space-between my-6">
                  <VCheckbox v-model="form.remember" label="Simpan Login" />
                  <RouterLink class="text-primary" :to="{ name: 'lupa-password' }">
                    Lupa Password?
                  </RouterLink>
                </div>

                <VBtn block type="submit" :loading="loadingButton" :disabled="loadingButton"> Login </VBtn>

                <template v-if="googleOAuthEnabled">
                  <div class="d-flex align-center my-4">
                    <VDivider />
                    <span class="mx-3 text-caption text-disabled">atau</span>
                    <VDivider />
                  </div>
                  <VBtn type="button" block variant="outlined" color="primary" prepend-icon="tabler-brand-google"
                    :loading="loadingGoogle" :disabled="loadingGoogle" @click="loginWithGoogle">
                    Login dengan akun belajar.id
                  </VBtn>
                </template>
              </VCol>
              <VCol cols="12" class="text-center" v-if="allowRegister">
                <span>Pengguna Baru?</span>
                <RouterLink class="text-primary ms-1" :to="{ name: 'register' }">
                  Register Disini
                </RouterLink>
              </VCol>
            </VRow>
          </VForm>
        </VCardText>
        <VCardText></VCardText>
      </VCard>
    </VCol>
  </VRow>

  <VDialog v-model="selectDialog" max-width="480" persistent>
    <VCard title="Pilih Akun e-Rapor">
      <VCardText>
        <p class="text-body-2 mb-4">
          Akun belajar.id Anda tertaut dengan beberapa akun e-Rapor. Pilih akun yang ingin digunakan untuk masuk:
        </p>
        <VList lines="two" border rounded>
          <VListItem v-for="acc in candidateAccounts" :key="acc.user_id"
            :disabled="Boolean(selectingUserId)"
            @click="chooseCandidateAccount(acc.user_id)">
            <VListItemTitle class="font-weight-medium">
              {{ acc.name }}
            </VListItemTitle>
            <VListItemSubtitle>
              {{ acc.email }}
              <div class="d-flex flex-wrap gap-1 mt-1">
                <VChip v-for="r in acc.roles" :key="r" size="x-small" color="primary" variant="tonal">
                  {{ r }}
                </VChip>
              </div>
            </VListItemSubtitle>
            <template #append>
              <VProgressCircular v-if="selectingUserId === acc.user_id" indeterminate size="20" color="primary" />
              <VIcon v-else icon="tabler-chevron-right" />
            </template>
          </VListItem>
        </VList>
      </VCardText>
      <VCardActions>
        <VSpacer />
        <VBtn variant="text" color="secondary" :disabled="Boolean(selectingUserId)" @click="selectDialog = false">
          Batal
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style lang="scss">
@use "@core-scss/template/pages/page-auth";
</style>
