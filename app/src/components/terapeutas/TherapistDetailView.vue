<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

interface Therapist {
  uid: string
  name: string
  cpf: string | null
  cellphone: string | null
  birth_date: string | null
  email: string
  role: 'therapist' | 'master'
  is_active: boolean
  must_change_password: boolean
  created_at: string
}

const route = useRoute()
const therapist = ref<Therapist | null>(null)
const loading = ref(true)
const error = ref('')
const initials = computed(() => therapist.value?.name.trim().split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase() ?? '•')

async function load(uid: string) {
  loading.value = true
  error.value = ''
  therapist.value = null
  try {
    const response = await request(`/api/therapists/${uid}`)
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 404) throw new Error('Terapeuta não encontrado.')
    if (!response.ok) throw new Error('Não foi possível carregar o terapeuta.')
    therapist.value = (await response.json()).therapist
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o terapeuta.'
  } finally {
    loading.value = false
  }
}

function formatDateOnly(value: string) {
  const [year, month, day] = value.slice(0, 10).split('-').map(Number)
  return new Date(year, month - 1, day).toLocaleDateString('pt-BR')
}

function formatCpf(value: string | null) {
  const digits = value?.replace(/\D/g, '') ?? ''
  return digits.length === 11 ? digits.replace(/(\d{3})(\d{3})(\d{3})(\d{2})/, '$1.$2.$3-$4') : value || '—'
}

function formatCellphone(value: string | null) {
  const digits = value?.replace(/\D/g, '') ?? ''
  if (digits.length === 11) return digits.replace(/(\d{2})(\d{5})(\d{4})/, '($1) $2-$3')
  if (digits.length === 10) return digits.replace(/(\d{2})(\d{4})(\d{4})/, '($1) $2-$3')
  return value || '—'
}

watch(() => route.params.uid, (uid) => { if (typeof uid === 'string') load(uid) }, { immediate: true })
</script>

<template>
  <header class="section-heading heading-row profile-heading">
    <div>
      <span class="section-label">EQUIPE</span>
      <h2>Detalhes do profissional<span class="heading-dot">.</span></h2>
      <p class="subtitle">Identificação e acesso à plataforma.</p>
    </div>
    <RouterLink to="/terapeutas" class="secondary-button">← Voltar</RouterLink>
  </header>
  <p v-if="loading" class="empty-state" role="status">Carregando...</p>
  <p v-else-if="error" class="error notice-error" role="alert">{{ error }}</p>
  <section v-else-if="therapist" class="profile-card content-card">
    <div class="profile-summary">
      <div class="profile-avatar" aria-hidden="true">{{ initials }}</div>
      <div class="profile-primary">
        <h3>{{ therapist.name }}</h3>
        <p>{{ therapist.email }}</p>
      </div>
      <div class="profile-badges">
        <span class="profile-badge role-badge">{{ therapist.role === 'master' ? 'Administrador' : 'Colaborador' }}</span>
        <span class="profile-badge" :class="therapist.is_active ? 'active-badge' : 'inactive-badge'">{{ therapist.is_active ? 'Ativo' : 'Inativo' }}</span>
      </div>
    </div>

    <div class="profile-sections">
      <section class="profile-section" aria-labelledby="identification-title">
        <h4 id="identification-title">Identificação</h4>
        <dl class="profile-detail-grid">
          <div class="profile-detail"><dt>CPF</dt><dd>{{ formatCpf(therapist.cpf) }}</dd></div>
          <div class="profile-detail"><dt>Celular</dt><dd>{{ formatCellphone(therapist.cellphone) }}</dd></div>
          <div class="profile-detail"><dt>Data de nascimento</dt><dd>{{ therapist.birth_date ? formatDateOnly(therapist.birth_date) : '—' }}</dd></div>
        </dl>
      </section>

      <section class="profile-section" aria-labelledby="access-title">
        <h4 id="access-title">Acesso ao sistema</h4>
        <dl class="profile-detail-grid">
          <div class="profile-detail"><dt>E-mail de acesso</dt><dd>{{ therapist.email }}</dd></div>
          <div class="profile-detail"><dt>Senha</dt><dd>{{ therapist.must_change_password ? 'Troca pendente no primeiro acesso' : 'Senha definida pelo usuário' }}</dd></div>
        </dl>
      </section>
    </div>

    <footer class="profile-footer">
      <span>Usuário cadastrado em {{ formatDateOnly(therapist.created_at) }}</span>
    </footer>
  </section>
</template>

<style scoped>
.profile-heading { margin-bottom: 30px; }
.profile-card { margin-top: 0; padding: 0; overflow: hidden; }
.profile-summary { display: flex; align-items: center; gap: 18px; padding: 28px; background: var(--tenant-surface-subtle, #f7f9f7); border-bottom: 1px solid var(--tenant-border, #e5ece6); }
.profile-avatar { display: grid; flex: 0 0 58px; width: 58px; height: 58px; place-items: center; border-radius: 18px; background: var(--tenant-surface, #e7f0e8); color: var(--tenant-ink, #285d43); font-size: 19px; font-weight: 750; }
.profile-primary { min-width: 0; }
.profile-primary h3 { margin: 0 0 5px; color: var(--tenant-ink, #294a38); font-family: Georgia, serif; font-size: 24px; font-weight: 400; }
.profile-primary p { overflow-wrap: anywhere; }
.profile-badges { display: flex; flex-wrap: wrap; gap: 8px; margin-left: auto; }
.profile-badge { display: inline-flex; align-items: center; min-height: 28px; padding: 0 11px; border-radius: 20px; font-size: 11px; font-weight: 700; }
.role-badge { background: var(--tenant-surface, #eaf2eb); color: var(--tenant-ink, #285d43); }
.active-badge { background: #eaf5ec; color: #356d49; }
.inactive-badge { background: #f2eeee; color: #8a5555; }
.profile-sections { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); }
.profile-section { min-width: 0; padding: 26px 28px; }
.profile-section + .profile-section { border-left: 1px solid var(--tenant-border, #e5ece6); }
.profile-section h4 { margin: 0 0 18px; color: var(--tenant-ink, #294a38); font-size: 13px; font-weight: 750; }
.profile-detail-grid { display: grid; gap: 16px; margin: 0; }
.profile-detail { min-width: 0; }
.profile-detail dt { margin-bottom: 5px; color: var(--tenant-muted, #718379); font-size: 11px; font-weight: 650; }
.profile-detail dd { margin: 0; color: var(--tenant-ink, #233832); font-size: 14px; font-weight: 650; overflow-wrap: anywhere; }
.profile-footer { padding: 15px 28px; border-top: 1px solid var(--tenant-border, #e5ece6); color: var(--tenant-muted, #718379); font-size: 11px; }
@media (max-width: 760px) {
  .profile-summary { align-items: flex-start; flex-wrap: wrap; padding: 22px; }
  .profile-badges { width: 100%; margin-left: 76px; }
  .profile-sections { grid-template-columns: 1fr; }
  .profile-section { padding: 22px; }
  .profile-section + .profile-section { border-top: 1px solid var(--tenant-border, #e5ece6); border-left: 0; }
  .profile-footer { padding: 15px 22px; }
}
</style>
