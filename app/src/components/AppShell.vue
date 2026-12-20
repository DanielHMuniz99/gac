<script setup lang="ts">
import { watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import type { User } from '../api'
import BreadcrumbNav from './BreadcrumbNav.vue'
import SideMenu from './SideMenu.vue'

const props = defineProps<{ tenantName: string; user: User; busy: boolean; error: string }>()
defineEmits<{ logout: []; 'session-expired': [] }>()

const route = useRoute()
const router = useRouter()

watchEffect(() => {
  if (route.meta.master && props.user.role !== 'master') router.replace('/')
})
</script>

<template>
  <div class="workspace">
    <SideMenu :tenant-name="tenantName" :user="user" :busy="busy" @logout="$emit('logout')" />
    <main class="workspace-main">
      <header class="workspace-header">
        <span>PLATAFORMA DE CUIDADO</span>
        <span class="header-user">{{ user.name }}</span>
      </header>
      <div class="workspace-content">
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <BreadcrumbNav v-if="!route.meta.master || user.role === 'master'" />
        <RouterView v-slot="{ Component }">
          <component
            :is="Component"
            v-if="!route.meta.master || user.role === 'master'"
            v-bind="route.name === 'home' ? { user } : {}"
            @session-expired="$emit('session-expired')"
          />
        </RouterView>
      </div>
    </main>
  </div>
</template>
