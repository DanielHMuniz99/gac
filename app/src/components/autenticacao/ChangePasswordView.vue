<script setup lang="ts">
import { ref } from 'vue'
import { getCsrfToken, request, type User } from '../../api'
import BrandMark from '../BrandMark.vue'

const props = defineProps<{ tenantName: string; user: User; busy: boolean }>()
const emit = defineEmits<{ updated: [user: User]; logout: []; 'session-expired': [] }>()

const currentPassword = ref('')
const password = ref('')
const confirmation = ref('')
const saving = ref(false)
const error = ref('')

async function submit() {
  error.value = ''
  if (password.value !== confirmation.value) {
    error.value = 'A confirmação não corresponde à nova senha.'
    return
  }
  saving.value = true
  try {
    const token = await getCsrfToken()
    const response = await request('/api/password', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({
        current_password: currentPassword.value,
        password: password.value,
        password_confirmation: confirmation.value,
      }),
    })
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 429) throw new Error('Muitas tentativas. Aguarde um minuto e tente novamente.')
    if (response.status === 422) {
      const data: { errors?: Record<string, string[]> } = await response.json()
      if (data.errors?.current_password) throw new Error('A senha atual está incorreta.')
      if (data.errors?.password) throw new Error('A nova senha deve ter de 8 a 72 caracteres e ser diferente da senha atual.')
      throw new Error('Verifique os dados informados.')
    }
    if (!response.ok) throw new Error('Não foi possível alterar a senha. Tente novamente.')
    const data: { user: User } = await response.json()
    emit('updated', data.user)
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível alterar a senha.'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <main class="password-page">
    <section class="password-card">
      <div class="mobile-brand" style="display: flex"><BrandMark /><span>{{ tenantName }}<span class="brand-dot">.</span></span></div>
      <span class="section-label">PRIMEIRO ACESSO</span>
      <h2>Crie sua nova senha<span class="heading-dot">.</span></h2>
      <p class="subtitle">Olá, {{ props.user.name }}. Por segurança, defina uma senha pessoal antes de continuar.</p>
      <form @submit.prevent="submit">
        <label for="current-password">Senha atual (temporária)</label>
        <input id="current-password" v-model="currentPassword" type="password" required autocomplete="current-password" />
        <label for="new-password">Nova senha</label>
        <input id="new-password" v-model="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" placeholder="Mínimo de 8 caracteres" />
        <label for="confirm-password">Confirmar nova senha</label>
        <input id="confirm-password" v-model="confirmation" type="password" required minlength="8" maxlength="72" autocomplete="new-password" />
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <button class="submit" type="submit" :disabled="saving">{{ saving ? 'Salvando...' : 'Salvar nova senha' }}</button>
      </form>
      <button class="logout-button password-logout" type="button" :disabled="busy" @click="emit('logout')">Sair da conta</button>
    </section>
  </main>
</template>
