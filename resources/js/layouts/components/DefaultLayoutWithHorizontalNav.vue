<script setup>
import navItems from '@/navigation/horizontal';
import { themeConfig } from '@themeConfig';
// Components
import Footer from '@/layouts/components/Footer.vue';
import NavbarShortcuts from '@/layouts/components/NavbarShortcuts.vue';
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue';
import UserProfile from '@/layouts/components/UserProfile.vue';
import { HorizontalNavLayout } from '@layouts';
import { muatTandaKesehatan } from '@/utils/tandaKesehatan'

// Tanda di menu Kesehatan & Log bila Cek Kesehatan menemukan masalah (khusus Admin; hasil disimpan 10 menit).
const ability = useAbility()
onMounted(() => {
  if (ability.can('read', 'Administrator'))
    muatTandaKesehatan(useCookie('semester').value?.semester_id)
})
</script>

<template>
  <HorizontalNavLayout :nav-items="navItems">
    <!-- 👉 navbar -->
    <template #navbar>
      <RouterLink to="/" class="app-logo d-flex align-center gap-x-3">
        <img :src="themeConfig.app.logo" height="24" />
        <h1 class="app-title font-weight-bold leading-normal text-xl text-capitalize">
          {{ themeConfig.app.title }} &raquo; {{ $sekolah?.nama }} | {{ $semester?.nama }}
        </h1>
      </RouterLink>
      <VSpacer />

      <NavbarThemeSwitcher />
      <NavbarShortcuts class="me-2" />
      <UserProfile />
    </template>

    <!-- 👉 Pages -->
    <slot />

    <!-- 👉 Footer -->
    <template #footer>
      <Footer />
    </template>
  </HorizontalNavLayout>
</template>
