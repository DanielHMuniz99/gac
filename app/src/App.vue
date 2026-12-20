<script setup lang="ts">
import { inject, onMounted, ref } from 'vue'
import { getCsrfToken, request, type User } from './api'
import { appearanceKey } from './appearance'
import AppShell from './components/AppShell.vue'
import BrandMark from './components/BrandMark.vue'
import ChangePasswordView from './components/autenticacao/ChangePasswordView.vue'

defineProps<{ tenantName: string }>()
const appearance = inject(appearanceKey)

const email = ref('')
const password = ref('')
const showPassword = ref(false)
const user = ref<User | null>(null)
const loading = ref(true)
const busy = ref(false)
const error = ref('')

async function loadSession() {
  loading.value = true
  error.value = ''
  try {
    const response = await request('/api/session')
    if (!response.ok) throw new Error('Não foi possível verificar sua sessão. Tente novamente.')
    const data: { user: User | null } = await response.json()
    user.value = data.user
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível verificar sua sessão.'
  } finally {
    loading.value = false
  }
}

async function login() {
  busy.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/session', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ email: email.value.trim(), password: password.value }),
    })
    if (response.status === 422) throw new Error('E-mail ou senha inválidos.')
    if (response.status === 429) throw new Error('Muitas tentativas. Aguarde um minuto e tente novamente.')
    if (!response.ok) throw new Error('Não foi possível entrar. Tente novamente.')
    const data: { user: User } = await response.json()
    user.value = data.user
    password.value = ''
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível entrar.'
  } finally {
    busy.value = false
  }
}

async function logout() {
  busy.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/session', {
      method: 'DELETE',
      headers: { 'X-CSRF-TOKEN': token },
    })
    if (!response.ok) throw new Error('Não foi possível sair. Tente novamente.')
    user.value = null
    email.value = ''
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível sair.'
  } finally {
    busy.value = false
  }
}

onMounted(loadSession)
</script>

<template>
  <ChangePasswordView v-if="!loading && user?.must_change_password" :tenant-name="tenantName" :user="user" :busy="busy" @updated="user = $event" @logout="logout" @session-expired="loadSession" />
  <AppShell v-else-if="!loading && user" :tenant-name="tenantName" :user="user" :busy="busy" :error="error" @logout="logout" @session-expired="loadSession" />
  <div v-else-if="loading" class="boot-screen" role="status"><span class="sr-only">Verificando sessão...</span></div>
  <main v-else class="page">
    <section class="intro" aria-label="Apresentação">
      <a class="brand" href="/" :aria-label="`${tenantName}, início`">
        <BrandMark />
        <span>{{ tenantName }}<span class="brand-dot">.</span></span>
      </a>
      <div class="intro-content">
        <span class="eyebrow"><span class="eyebrow-dot"></span> CUIDADO EM CADA ETAPA</span>
        <h1>Mais cuidado.<br /><em>Mais conexão.</em></h1>
        <p>{{ appearance?.login_message || 'Um espaço para acompanhar jornadas, organizar informações e cuidar do que realmente importa.' }}</p>
        <div class="intro-line"></div>
        <span class="intro-note">FEITO PARA QUEM CUIDA DE PESSOAS</span>
      </div>
      <div class="intro-footer">{{ tenantName }} <span>•</span> Plataforma de cuidado</div>
      <div class="decoration decoration-one" aria-hidden="true"></div>
      <div class="decoration decoration-two" aria-hidden="true"></div>
    </section>

    <section class="login-panel">
      <div class="mobile-brand"><BrandMark /><span>{{ tenantName }}<span class="brand-dot">.</span></span></div>
      <div class="form-wrap">
        <span class="section-label">ÁREA DE ACESSO</span>
        <h2>Boas-vindas de volta<span class="heading-dot">.</span></h2>
        <p class="subtitle">Entre com suas credenciais para acessar a plataforma.</p>
        <form @submit.prevent="login">
          <label for="email">E-mail</label>
          <input id="email" v-model="email" type="email" placeholder="seuemail@exemplo.com" autocomplete="username" required maxlength="255" />
          <label for="password">Senha</label>
          <div class="password-field">
            <input id="password" v-model="password" :type="showPassword ? 'text' : 'password'" placeholder="Digite sua senha" autocomplete="current-password" required />
            <button type="button" class="toggle-password" :aria-label="showPassword ? 'Ocultar senha' : 'Mostrar senha'" :aria-pressed="showPassword" @click="showPassword = !showPassword">
              {{ showPassword ? 'Ocultar' : 'Mostrar' }}
            </button>
          </div>
          <p v-if="error" class="error" role="alert">{{ error }}</p>
          <button class="submit" type="submit" :disabled="busy">{{ busy ? 'Entrando...' : 'Entrar na plataforma' }} <span aria-hidden="true">→</span></button>
        </form>
        <div class="access-note"><span class="lock" aria-hidden="true">⌁</span><p>Acesso restrito a usuários autorizados.<br />Precisa de acesso? Entre em contato com o administrador.</p></div>
      </div>
      <div class="panel-footer">Cuidado começa com conexão. <span>{{ tenantName }} © {{ new Date().getFullYear() }}</span></div>
    </section>
  </main>
</template>
