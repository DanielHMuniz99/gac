<script setup lang="ts">
import { ref, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { User } from '../api'
import BreadcrumbNav from './BreadcrumbNav.vue'
import SideMenu from './menu/SideMenu.vue'

const props = defineProps<{ tenantName: string; user: User; busy: boolean; error: string }>()
defineEmits<{ logout: []; 'session-expired': [] }>()

const route = useRoute()
const router = useRouter()
const menuOpen = ref(true)

watchEffect(() => {
  if (route.meta.master && props.user.role !== 'master') router.replace('/')
})
</script>

<template>
  <div class="workspace">
    <div id="side-menu" class="menu-frame" :class="{ 'menu-closed': !menuOpen }" :inert="!menuOpen">
      <div class="menu-clip">
        <SideMenu :tenant-name="tenantName" :user="user" :busy="busy" @logout="$emit('logout')" />
      </div>
    </div>
    <main class="workspace-main">
      <header class="workspace-header">
        <div class="header-start">
          <button
            type="button"
            class="menu-toggle"
            :aria-label="menuOpen ? 'Esconder menu lateral' : 'Mostrar menu lateral'"
            :title="menuOpen ? 'Esconder menu lateral' : 'Mostrar menu lateral'"
            :aria-expanded="menuOpen"
            aria-controls="side-menu"
            @click="menuOpen = !menuOpen"
          >
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
              <path d="M4 6h16M4 12h16M4 18h16" />
            </svg>
          </button>
          <span class="header-title">PLATAFORMA DE CUIDADO</span>
        </div>
        <span class="header-user">{{ user.name }}</span>
      </header>
      <div class="workspace-content">
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <BreadcrumbNav v-if="!route.meta.master || user.role === 'master'" />
        <RouterView v-slot="{ Component }">
          <component
            :is="Component"
            v-if="!route.meta.master || user.role === 'master'"
            v-bind="route.name === 'home' || route.name === 'appointments' ? { user } : ['therapists', 'therapist-new'].includes(String(route.name)) ? { tenantName } : {}"
            @session-expired="$emit('session-expired')"
          />
        </RouterView>
      </div>
    </main>
  </div>
</template>

<style scoped>
.menu-frame { display: grid; flex: 0 0 auto; width: 250px; min-width: 0; grid-template-columns: 250px; overflow: hidden; transition: width .25s ease; }
.menu-frame.menu-closed { width: 0; }
.menu-clip { min-width: 0; min-height: 0; overflow: hidden; }
.menu-clip :deep(.sidebar) { height: 100%; }
.header-start { display: flex; align-items: center; gap: 14px; min-width: 0; }
.menu-toggle { display: grid; flex-shrink: 0; place-items: center; width: 38px; height: 38px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; background: #fff; color: var(--tenant-ink, #385044); }
.menu-toggle:hover { background: var(--tenant-surface, #edf5ef); }
.menu-toggle svg { width: 19px; height: 19px; }
@media (max-width: 760px) {
  .menu-frame { width: 100%; grid-template-columns: minmax(0, 1fr); grid-template-rows: 1fr; transition: grid-template-rows .25s ease; }
  .menu-frame.menu-closed { width: 100%; grid-template-rows: minmax(0, 0fr); }
  .menu-clip :deep(.sidebar) { height: auto; }
}
@media (max-width: 400px) {
  .header-title { display: none; }
}
@media (prefers-reduced-motion: reduce) {
  .menu-frame { transition: none; }
}
</style>
