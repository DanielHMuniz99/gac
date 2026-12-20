<script setup lang="ts">
import { onMounted, provide, ref, watchEffect } from 'vue'
import App from './App.vue'
import { request } from './api'
import { appearanceKey, type TenantAppearance } from './appearance'
import TenantInvitationView from './components/autenticacao/TenantInvitationView.vue'

defineProps<{ invitation: boolean }>()

const tenantName = ref('')
const appearance = ref<TenantAppearance>({ browser_title: null, primary_color: null, login_message: null, logo_url: null })
provide(appearanceKey, appearance)
const error = ref('')
const loading = ref(true)

watchEffect(() => {
  if (tenantName.value) document.title = appearance.value.browser_title || tenantName.value
  const root = document.documentElement
  const color = appearance.value.primary_color
  if (!color) {
    delete root.dataset.tenantTheme
    root.style.removeProperty('--tenant-primary')
    root.style.removeProperty('--tenant-on-primary')
    return
  }
  root.dataset.tenantTheme = 'custom'
  root.style.setProperty('--tenant-primary', color)
  const channels = [1, 3, 5].map((offset) => {
    const value = parseInt(color.slice(offset, offset + 2), 16) / 255
    return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4
  })
  const luminance = 0.2126 * channels[0]! + 0.7152 * channels[1]! + 0.0722 * channels[2]!
  root.style.setProperty('--tenant-on-primary', luminance > 0.179 ? '#000' : '#fff')
})

async function loadTenant() {
  loading.value = true
  error.value = ''
  try {
    const response = await request('/api/tenant')
    if (response.status === 404) throw new Error('Empresa não encontrada ou indisponível.')
    if (!response.ok) throw new Error('Não foi possível carregar os dados da empresa.')
    const data: { name?: unknown; appearance: TenantAppearance } = await response.json()
    if (typeof data.name !== 'string' || !data.name.trim()) throw new Error('O nome da empresa não está disponível.')
    tenantName.value = data.name
    appearance.value = data.appearance
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar os dados da empresa.'
  } finally {
    loading.value = false
  }
}

onMounted(loadTenant)
</script>

<template>
  <div v-if="loading" class="boot-screen" role="status"><span class="sr-only">Carregando empresa...</span></div>
  <main v-else-if="error" class="tenant-error-page">
    <p role="alert">{{ error }}</p>
    <button type="button" @click="loadTenant">Tentar novamente</button>
  </main>
  <TenantInvitationView v-else-if="invitation" :tenant-name="tenantName" />
  <App v-else :tenant-name="tenantName" />
</template>

<style scoped>
.tenant-error-page { min-height: 100svh; display: grid; place-content: center; justify-items: center; gap: 16px; padding: 24px; text-align: center; color: #3d4b40; }
.tenant-error-page button { padding: 10px 18px; border: 0; border-radius: 6px; background: #285640; color: white; font: inherit; }
</style>
