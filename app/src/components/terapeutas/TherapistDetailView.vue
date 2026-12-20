<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

interface Therapist {
  uid: string
  name: string
  cpf: string
  cellphone: string
  birth_date: string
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

function formatDate(value: string) {
  return new Date(value).toLocaleDateString('pt-BR')
}

watch(() => route.params.uid, (uid) => { if (typeof uid === 'string') load(uid) }, { immediate: true })
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">EQUIPE</span>
      <h2>{{ therapist?.name ?? 'Terapeuta' }}<span class="heading-dot">.</span></h2>
    <p class="subtitle">Detalhes do usuário da empresa.</p>
    </div>
    <RouterLink to="/terapeutas" class="secondary-button">← Voltar</RouterLink>
  </div>
  <p v-if="loading" class="empty-state" role="status">Carregando...</p>
  <p v-else-if="error" class="error notice-error" role="alert">{{ error }}</p>
  <section v-else-if="therapist" class="content-card form-card">
    <h3>Dados do usuário</h3>
    <dl class="detail-list">
      <dt>Nome</dt><dd>{{ therapist.name }}</dd>
      <dt>CPF</dt><dd>{{ therapist.cpf || '—' }}</dd>
      <dt>Celular</dt><dd>{{ therapist.cellphone || '—' }}</dd>
      <dt>Data de nascimento</dt><dd>{{ therapist.birth_date ? formatDate(therapist.birth_date) : '—' }}</dd>
      <dt>E-mail</dt><dd>{{ therapist.email }}</dd>
      <dt>Tipo de acesso</dt><dd>{{ therapist.role === 'master' ? 'Administrador' : 'Colaborador' }}</dd>
      <dt>Status</dt><dd><span class="status-badge">{{ therapist.is_active ? 'Ativo' : 'Inativo' }}</span></dd>
      <dt>Senha</dt><dd>{{ therapist.must_change_password ? 'Troca pendente no primeiro acesso' : 'Definida pelo terapeuta' }}</dd>
      <dt>Cadastrado em</dt><dd>{{ formatDate(therapist.created_at) }}</dd>
    </dl>
  </section>
</template>
