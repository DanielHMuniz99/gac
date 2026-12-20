<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { getCsrfToken, request } from './api'

interface Admin {
  id: number
  name: string
  email: string
}

interface Tenant {
  id: number
  name: string
  slug: string
  database_name: string
  is_active: boolean
  status: 'provisioning' | 'active' | 'failed'
  provisioning_error: string | null
  created_at: string
}

const admin = ref<Admin | null>(null)
const localMasterPasswordEnabled = ref(false)
const tenants = ref<Tenant[]>([])
const email = ref('')
const password = ref('')
const name = ref('')
const slug = ref('')
const slugManuallyEdited = ref(false)
const masterName = ref('')
const masterEmail = ref('')
const domainSuffix = window.location.hostname.split('.').slice(1).join('.')
const portSuffix = window.location.port ? `:${window.location.port}` : ''
const loading = ref(true)
const busy = ref(false)
const error = ref('')
const notice = ref('')

function messageFrom(data: unknown, fallback: string): string {
  if (typeof data === 'object' && data !== null && 'errors' in data) {
    const errors = (data as { errors?: Record<string, string[]> }).errors
    const first = errors ? Object.values(errors).flat()[0] : undefined
    if (first) return first
  }
  if (typeof data === 'object' && data !== null && 'message' in data) {
    const message = (data as { message?: unknown }).message
    if (typeof message === 'string') return message
  }
  return fallback
}

async function loadTenants() {
  const response = await request('/api/platform/tenants')
  if (!response.ok) throw new Error('Não foi possível carregar a lista de empresas.')
  const data: { tenants: Tenant[] } = await response.json()
  tenants.value = data.tenants
}

async function refreshTenants() {
  error.value = ''
  try {
    await loadTenants()
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível atualizar a lista.'
  }
}

async function loadSession() {
  loading.value = true
  error.value = ''
  try {
    const response = await request('/api/platform/session')
    if (!response.ok) throw new Error('Não foi possível verificar a sessão.')
    const data: { admin: Admin | null; local_master_password_enabled: boolean } = await response.json()
    admin.value = data.admin
    localMasterPasswordEnabled.value = data.local_master_password_enabled
    if (admin.value) await loadTenants()
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível verificar a sessão.'
  } finally {
    loading.value = false
  }
}

async function login() {
  busy.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/platform/session', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ email: email.value.trim(), password: password.value }),
    })
    const data = await response.json()
    if (!response.ok) throw new Error(messageFrom(data, 'Não foi possível entrar.'))
    admin.value = data.admin
    localMasterPasswordEnabled.value = data.local_master_password_enabled
    password.value = ''
    await loadTenants()
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível entrar.'
  } finally {
    busy.value = false
  }
}

async function createTenant() {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/platform/tenants', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({
        name: name.value.trim(),
        slug: slug.value.trim().toLowerCase(),
        master_name: masterName.value.trim(),
        master_email: masterEmail.value.trim(),
      }),
    })
    const data = await response.json()
    if (!response.ok) throw new Error(messageFrom(data, 'Não foi possível cadastrar a empresa.'))
    notice.value = localMasterPasswordEnabled.value
      ? `A empresa foi cadastrada. O banco e o usuário master ${masterEmail.value.trim()} serão preparados em segundo plano.`
      : `A empresa foi cadastrada. O banco será preparado e o convite será enviado para ${masterEmail.value.trim()}.`
    name.value = ''
    slug.value = ''
    slugManuallyEdited.value = false
    masterName.value = ''
    masterEmail.value = ''
    await loadTenants()
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível cadastrar a empresa.'
  } finally {
    busy.value = false
  }
}

async function retryTenant(tenant: Tenant) {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request(`/api/platform/tenants/${tenant.id}/retry`, {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': token },
    })
    const data = await response.json()
    if (!response.ok) throw new Error(messageFrom(data, 'Não foi possível repetir o provisionamento.'))
    notice.value = `Novo provisionamento solicitado para ${tenant.name}.`
    await loadTenants()
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível repetir o provisionamento.'
  } finally {
    busy.value = false
  }
}

async function logout() {
  busy.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/platform/session', {
      method: 'DELETE',
      headers: { 'X-CSRF-TOKEN': token },
    })
    if (!response.ok) throw new Error('Não foi possível encerrar a sessão.')
    admin.value = null
    tenants.value = []
    email.value = ''
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível sair.'
  } finally {
    busy.value = false
  }
}

function statusLabel(status: Tenant['status']): string {
  return { provisioning: 'Provisionando', active: 'Ativa', failed: 'Falha' }[status]
}

function tenantUrl(slug: string): string {
  return `${window.location.protocol}//${slug}.${domainSuffix}${portSuffix}`
}

function suggestSlug() {
  if (!slugManuallyEdited.value) {
    slug.value = name.value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 63)
  }
}

onMounted(loadSession)
</script>

<template>
  <main class="admin-page">
    <header class="admin-header">
      <a class="admin-brand" href="/">Plataforma<span>.</span><small>ADMINISTRAÇÃO DA PLATAFORMA</small></a>
      <button v-if="admin" class="secondary-button" type="button" :disabled="busy" @click="logout">Sair</button>
    </header>

    <div v-if="loading" class="admin-loading" role="status">Verificando sessão...</div>
    <section v-else-if="!admin" class="admin-login card">
      <span class="admin-eyebrow">ACESSO RESTRITO</span>
      <h1>Administração da plataforma</h1>
      <p>Entre com sua conta administrativa para gerenciar empresas.</p>
      <form @submit.prevent="login">
        <label for="admin-email">E-mail</label>
        <input id="admin-email" v-model="email" type="email" autocomplete="username" maxlength="255" required />
        <label for="admin-password">Senha</label>
        <input id="admin-password" v-model="password" type="password" autocomplete="current-password" required />
        <p v-if="error" class="feedback error" role="alert">{{ error }}</p>
        <button class="primary-button" type="submit" :disabled="busy">{{ busy ? 'Entrando...' : 'Entrar' }}</button>
      </form>
    </section>

    <template v-else>
      <section class="admin-heading">
        <div>
          <span class="admin-eyebrow">PAINEL PRIVADO</span>
          <h1>Empresas</h1>
          <p>Gerencie bancos isolados e usuários master.</p>
        </div>
        <span class="admin-account">{{ admin.name }}</span>
      </section>

      <p v-if="error" class="feedback error" role="alert">{{ error }}</p>
      <p v-if="notice" class="feedback success" role="status">{{ notice }}</p>

      <section class="card tenant-list">
        <div class="section-heading">
          <div><h2>Empresas cadastradas</h2><p>{{ tenants.length }} empresa(s) no registro central</p></div>
          <button class="secondary-button" type="button" :disabled="busy" @click="refreshTenants">Atualizar lista</button>
        </div>
        <div v-if="tenants.length" class="tenant-table-wrap">
          <table>
            <thead><tr><th>Empresa</th><th>Subdomínio</th><th>Banco isolado</th><th>Status</th><th></th></tr></thead>
            <tbody>
              <tr v-for="tenant in tenants" :key="tenant.id">
                <td><strong>{{ tenant.name }}</strong><small v-if="tenant.provisioning_error" class="tenant-error">{{ tenant.provisioning_error }}</small></td>
                <td><a :href="tenantUrl(tenant.slug)" target="_blank" rel="noreferrer">{{ tenant.slug }}.{{ domainSuffix }}</a></td>
                <td>{{ tenant.database_name }}</td>
                <td><span class="status" :class="`status-${tenant.status}`">{{ statusLabel(tenant.status) }}</span></td>
                <td><button v-if="tenant.status === 'failed'" class="secondary-button" type="button" :disabled="busy" @click="retryTenant(tenant)">Tentar novamente</button></td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-else class="empty-state">Nenhuma empresa cadastrada.</p>
      </section>

      <section class="card create-tenant">
        <div class="section-heading">
          <div><h2>Cadastrar empresa</h2><p>{{ localMasterPasswordEnabled ? 'O banco e o master serão criados em segundo plano. O master usará a senha local configurada.' : 'O banco será criado em segundo plano; o master receberá um convite para definir a senha.' }}</p></div>
        </div>
        <form class="tenant-form" @submit.prevent="createTenant">
          <label for="company-name">Nome da empresa</label>
          <input id="company-name" v-model="name" type="text" maxlength="255" required @input="suggestSlug" />
          <label for="company-slug">Subdomínio</label>
          <div class="slug-field"><input id="company-slug" v-model="slug" type="text" maxlength="63" pattern="[a-z0-9]([a-z0-9-]*[a-z0-9])?" required @input="slugManuallyEdited = true" /><span>.{{ domainSuffix }}</span></div>
          <label for="master-name">Nome do usuário master</label>
          <input id="master-name" v-model="masterName" type="text" maxlength="255" required />
          <label for="master-email">{{ localMasterPasswordEnabled ? 'E-mail do usuário master' : 'E-mail para convite' }}</label>
          <input id="master-email" v-model="masterEmail" type="email" maxlength="255" required />
          <button class="primary-button" type="submit" :disabled="busy">{{ busy ? 'Enviando...' : localMasterPasswordEnabled ? 'Criar empresa' : 'Criar empresa e enviar convite' }}</button>
        </form>
      </section>
    </template>
  </main>
</template>

<style scoped>
.admin-page{min-height:100vh;background:#f6f7f5;color:#202720;padding:0 clamp(20px,5vw,72px) 64px;font-family:Inter,ui-sans-serif,system-ui,sans-serif}
.admin-header{height:88px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #e3e7e1}
.admin-brand{color:#254b3b;text-decoration:none;font-size:23px;font-weight:750;letter-spacing:-.7px}.admin-brand span{color:#c4934d}.admin-brand small{display:block;color:#748078;font-size:9px;letter-spacing:1.6px;font-weight:650;margin-top:3px}
.admin-loading{max-width:760px;margin:100px auto;text-align:center;color:#66736a}
.card{background:white;border:1px solid #e2e7e0;border-radius:12px;box-shadow:0 6px 24px #223a2410}
.admin-login{max-width:460px;margin:90px auto;padding:38px}.admin-eyebrow{font-size:10px;font-weight:750;letter-spacing:1.6px;color:#8b7148}.admin-login h1,.admin-heading h1{font-size:30px;letter-spacing:-1px;margin:12px 0 8px}.admin-login p,.admin-heading p,.section-heading p{color:#68746b;font-size:14px;line-height:1.6}
form label{display:block;margin:20px 0 7px;font-size:12px;font-weight:650;color:#3d4b40}input{width:100%;height:44px;padding:0 12px;border:1px solid #d8ded7;border-radius:6px;background:#fff;color:#202720;font:inherit;outline:none}input:focus{border-color:#47765c;box-shadow:0 0 0 3px #47765c18}
.primary-button,.secondary-button{border:0;border-radius:6px;font:inherit;font-weight:650;cursor:pointer}.primary-button{display:block;width:100%;height:46px;margin-top:24px;background:#285640;color:white}.primary-button:hover{background:#1e4633}.primary-button:disabled,.secondary-button:disabled{opacity:.55;cursor:wait}.secondary-button{padding:9px 13px;background:#edf2ed;color:#365943}.admin-heading{display:flex;align-items:end;justify-content:space-between;padding:42px 0 22px}.admin-heading h1{margin-top:8px}.admin-heading p{margin:0}.admin-account{font-size:13px;color:#59665d;padding-bottom:7px}
.feedback{padding:12px 15px;border-radius:6px;font-size:13px;margin:14px 0}.error{background:#fff0ee;color:#a33c30}.success{background:#eaf4ea;color:#35613e}
.tenant-list,.create-tenant{padding:24px;margin-top:20px}.section-heading{display:flex;justify-content:space-between;align-items:start}.section-heading h2{margin:0;font-size:18px}.section-heading p{margin:6px 0 0}
.tenant-table-wrap{overflow:auto;margin-top:18px}table{width:100%;border-collapse:collapse;font-size:13px;text-align:left}th{font-size:10px;letter-spacing:.8px;text-transform:uppercase;color:#778178;font-weight:700}th,td{padding:13px 10px;border-bottom:1px solid #edf0ec}td small{display:block;margin-top:4px}td strong{font-weight:650}.tenant-error{max-width:290px;color:#a33c30}.status{display:inline-block;padding:5px 9px;border-radius:20px;font-size:11px;font-weight:700}.status-active{background:#e7f4e9;color:#35613e}.status-provisioning{background:#fff4df;color:#8a642c}.status-failed{background:#fff0ee;color:#a33c30}.empty-state{margin:24px 0 4px;color:#778178;font-size:13px}
.tenant-form{display:grid;grid-template-columns:1fr 1fr;column-gap:20px;align-items:end}.tenant-form label{margin:18px 0 7px}.tenant-form .primary-button{grid-column:1/-1;max-width:360px}.slug-field{display:flex;align-items:center;gap:8px}.slug-field span{white-space:nowrap;color:#68746b;font-size:12px}
@media(max-width:700px){.admin-heading{align-items:start;gap:16px;flex-direction:column}.tenant-form{grid-template-columns:1fr}.tenant-form .primary-button{grid-column:auto}.slug-field span{font-size:10px}.admin-login{margin:48px auto;padding:26px}.tenant-list,.create-tenant{padding:18px}}
</style>
