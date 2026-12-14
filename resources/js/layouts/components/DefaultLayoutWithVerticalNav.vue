<script setup>
import navItems from '@/navigation/vertical'

// Components
import Footer from '@/layouts/components/Footer.vue'
import NavbarShortcuts from '@/layouts/components/NavbarShortcuts.vue'
import NavbarThemeSwitcher from '@/layouts/components/NavbarThemeSwitcher.vue'
import UserProfile from '@/layouts/components/UserProfile.vue'

// @layouts plugin
import { VerticalNavLayout } from '@layouts'
import { muatTandaKesehatan } from '@/utils/tandaKesehatan'

// Tanda di menu Kesehatan & Log bila Cek Kesehatan menemukan masalah (khusus Admin; hasil disimpan 10 menit).
const ability = useAbility()
onMounted(() => {
  if (ability.can('read', 'Administrator'))
    muatTandaKesehatan(useCookie('semester').value?.semester_id)
})
</script>

<template>
  <VerticalNavLayout :nav-items="navItems">
    <!-- 👉 navbar -->
    <template #navbar="{ toggleVerticalOverlayNavActive }">
      <div class="d-flex h-100 align-center">
        <IconBtn id="vertical-nav-toggle-btn" class="ms-n3 d-lg-none" @click="toggleVerticalOverlayNavActive(true)">
          <VIcon size="26" icon="tabler-menu-2" />
        </IconBtn>
        <h2 class="app-logo-title d-none d-md-block">{{ $sekolah?.nama }} | {{ $semester?.nama }}</h2>
        <VSpacer />
        <NavbarThemeSwitcher />
        <NavbarShortcuts class="me-1" />
        <UserProfile />
      </div>
    </template>

    <!-- 👉 Pages -->
    <slot />

    <!-- 👉 Footer -->
    <template #footer>
      <Footer />
    </template>
  </VerticalNavLayout>
</template>
