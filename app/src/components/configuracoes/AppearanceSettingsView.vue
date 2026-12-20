<script setup lang="ts">
import { inject, onBeforeUnmount, ref } from 'vue'
import { getCsrfToken, request } from '../../api'
import { appearanceKey, type TenantAppearance } from '../../appearance'

const emit = defineEmits<{ 'session-expired': [] }>()
const injectedAppearance = inject(appearanceKey)
if (!injectedAppearance) throw new Error('Configurações da empresa indisponíveis.')
const appearance = injectedAppearance

const title = ref(appearance.value.browser_title ?? '')
const color = ref(appearance.value.primary_color)
const message = ref(appearance.value.login_message ?? '')
const logo = ref<File | null>(null)
const preview = ref('')
const removeLogo = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const busy = ref(false)
const error = ref('')
const success = ref('')

function chooseLogo(event: Event) {
  const input = event.target as HTMLInputElement
  if (preview.value) URL.revokeObjectURL(preview.value)
  logo.value = input.files?.[0] ?? null
  preview.value = logo.value ? URL.createObjectURL(logo.value) : ''
  if (logo.value) removeLogo.value = false
}

function clearLogo() {
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = ''
  logo.value = null
  if (fileInput.value) fileInput.value.value = ''
  removeLogo.value = true
}

onBeforeUnmount(() => {
  if (preview.value) URL.revokeObjectURL(preview.value)
})

async function save() {
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const body = new FormData()
    body.append('browser_title', title.value.trim())
    body.append('primary_color', color.value ?? '')
    body.append('login_message', message.value.trim())
    body.append('remove_logo', removeLogo.value ? '1' : '0')
    if (logo.value) body.append('logo', logo.value)
    const response = await request('/api/settings/appearance', {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': token },
      body,
    })
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Somente o administrador da empresa pode alterar essas configurações.')
    if (response.status === 422) {
      const data: { errors?: Record<string, string[]> } = await response.json()
      if (data.errors?.logo) throw new Error('Envie uma imagem PNG, JPG ou WebP de até 1 MB.')
      throw new Error('Verifique o título, a mensagem e a cor informados.')
    }
    if (!response.ok) throw new Error('Não foi possível salvar as configurações. Tente novamente.')
    const data: { appearance: TenantAppearance } = await response.json()
    appearance.value = {
      ...data.appearance,
      logo_url: data.appearance.logo_url ? `${data.appearance.logo_url}?v=${Date.now()}` : null,
    }
    title.value = data.appearance.browser_title ?? ''
    color.value = data.appearance.primary_color
    message.value = data.appearance.login_message ?? ''
    if (preview.value) URL.revokeObjectURL(preview.value)
    preview.value = ''
    logo.value = null
    removeLogo.value = false
    if (fileInput.value) fileInput.value.value = ''
    success.value = 'Configurações salvas com sucesso.'
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar as configurações.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section>
    <span class="section-label">EMPRESA</span>
    <h2>Configurações</h2>
    <p class="subtitle">Personalize a identidade visual da sua empresa.</p>
    <form class="content-card form-card appearance-form" @submit.prevent="save">
      <h3>Aparência e acesso</h3>
      <label for="browser-title">Título da aba</label>
      <input id="browser-title" v-model="title" type="text" maxlength="100" placeholder="Nome da empresa" />
      <p class="appearance-help">Deixe vazio para usar o nome da empresa.</p>

      <label for="primary-color">Cor principal</label>
      <div class="appearance-color">
        <input id="primary-color" type="color" :value="color || '#285d43'" @input="color = ($event.target as HTMLInputElement).value" />
        <span>{{ color || 'Cor padrão' }}</span>
        <button type="button" class="secondary-button" @click="color = null">Usar cor padrão</button>
      </div>
      <p class="appearance-help">Os tons secundários são gerados automaticamente a partir da cor principal.</p>

      <label for="login-message">Mensagem na tela de acesso</label>
      <textarea id="login-message" v-model="message" maxlength="255" rows="3" placeholder="Mensagem padrão da plataforma"></textarea>
      <p class="appearance-help">Opcional; aparece na apresentação da tela de login.</p>

      <label for="logo">Logo da empresa</label>
      <div v-if="preview || (!removeLogo && appearance?.logo_url)" class="appearance-preview">
        <img :src="preview || appearance?.logo_url || ''" alt="Prévia da logo" />
      </div>
      <input id="logo" ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" @change="chooseLogo" />
      <p class="appearance-help">PNG, JPG ou WebP, até 1 MB.</p>
      <button v-if="preview || (!removeLogo && appearance?.logo_url)" type="button" class="secondary-button" @click="clearLogo">Remover logo</button>
      <p v-if="removeLogo" class="appearance-help">A logo será removida ao salvar.</p>

      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>
      <div><button type="submit" class="action-button" :disabled="busy">{{ busy ? 'Salvando...' : 'Salvar configurações' }}</button></div>
    </form>
  </section>
</template>
