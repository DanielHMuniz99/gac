<script setup lang="ts">
import { ref } from 'vue'
import { getCsrfToken, request } from '../../api'
import BrandMark from '../BrandMark.vue'

defineProps<{ tenantName: string }>()

const token = new URLSearchParams(window.location.hash.slice(1)).get('token') ?? ''
const email = ref('')
const password = ref('')
const passwordConfirmation = ref('')
const busy = ref(false)
const error = ref('')
const completed = ref(false)

async function acceptInvitation() {
  busy.value = true
  error.value = ''
  try {
    const csrf = await getCsrfToken()
    const response = await request('/api/invitation/accept', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify({
        email: email.value.trim(),
        token,
        password: password.value,
        password_confirmation: passwordConfirmation.value,
      }),
    })
    const data = await response.json()
    if (!response.ok) {
      const firstError = typeof data === 'object' && data !== null && 'errors' in data
        ? Object.values((data as { errors: Record<string, string[]> }).errors).flat()[0]
        : undefined
      throw new Error(firstError ?? 'Não foi possível concluir o convite.')
    }
    window.history.replaceState(null, '', window.location.pathname)
    completed.value = true
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à plataforma.' : cause instanceof Error ? cause.message : 'Não foi possível concluir o convite.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <main class="invite-page">
    <section class="invite-card">
      <a class="invite-brand" href="/"><BrandMark /> {{ tenantName }}<span>.</span></a>
      <template v-if="completed">
        <span class="invite-eyebrow">ACESSO CONFIGURADO</span>
        <h1>Sua senha está pronta.</h1>
        <p>Agora você já pode entrar na plataforma da sua empresa.</p>
        <a class="invite-button" href="/">Ir para o login</a>
      </template>
      <template v-else-if="!token">
        <span class="invite-eyebrow">CONVITE INDISPONÍVEL</span>
        <h1>Este link não é válido.</h1>
        <p>Solicite ao administrador da plataforma um novo convite.</p>
      </template>
      <template v-else>
        <span class="invite-eyebrow">PRIMEIRO ACESSO</span>
        <h1>Defina sua senha</h1>
        <p>Informe o e-mail que recebeu o convite e crie uma senha segura.</p>
        <form @submit.prevent="acceptInvitation">
          <label for="invite-email">E-mail do convite</label>
          <input id="invite-email" v-model="email" type="email" autocomplete="email" maxlength="255" required />
          <label for="invite-password">Nova senha</label>
          <input id="invite-password" v-model="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required />
          <label for="invite-confirmation">Confirme a senha</label>
          <input id="invite-confirmation" v-model="passwordConfirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required />
          <p v-if="error" class="invite-error" role="alert">{{ error }}</p>
          <button class="invite-button" type="submit" :disabled="busy">{{ busy ? 'Salvando...' : 'Definir senha' }}</button>
        </form>
        <p class="invite-note">O link expira em 7 dias e só pode ser usado uma vez.</p>
      </template>
    </section>
  </main>
</template>

<style scoped>
.invite-page{min-height:100vh;display:grid;place-items:center;background:#f6f7f5;padding:24px;font-family:Inter,ui-sans-serif,system-ui,sans-serif;color:#202720}.invite-card{width:min(100%,470px);padding:40px;background:white;border:1px solid #e2e7e0;border-radius:12px;box-shadow:0 8px 28px #223a2410}.invite-brand{display:block;margin-bottom:45px;color:#285640;text-decoration:none;font-size:23px;font-weight:750;overflow-wrap:anywhere}.invite-brand span{color:#c4934d}.invite-eyebrow{font-size:10px;font-weight:750;letter-spacing:1.6px;color:#8b7148}.invite-card h1{margin:11px 0 8px;font-size:28px;letter-spacing:-.8px}.invite-card p{color:#68746b;font-size:14px;line-height:1.6}.invite-card label{display:block;margin:20px 0 7px;font-size:12px;font-weight:650;color:#3d4b40}.invite-card input{width:100%;height:44px;padding:0 12px;border:1px solid #d8ded7;border-radius:6px;font:inherit}.invite-card input:focus{outline:2px solid #47765c30;border-color:#47765c}.invite-button{display:flex;width:100%;height:46px;align-items:center;justify-content:center;margin-top:24px;border:0;border-radius:6px;background:#285640;color:white;text-decoration:none;font:inherit;font-weight:650;cursor:pointer}.invite-button:disabled{opacity:.55;cursor:wait}.invite-error{padding:11px 13px;border-radius:6px;background:#fff0ee;color:#a33c30}.invite-note{margin-top:18px;font-size:12px!important}@media(max-width:500px){.invite-card{padding:28px}.invite-brand{margin-bottom:34px}}
</style>
