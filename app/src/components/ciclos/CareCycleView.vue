<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

interface Cycle {
  uid: string
  created_at: string
  opened_by: string | null
  patient: { uid: string; name: string; birth_date: string; guardian_name: string | null; phone: string | null; email: string | null }
}

const route = useRoute()
const cycle = ref<Cycle | null>(null)
const loading = ref(true)
const error = ref('')

async function load(uid: string) {
  loading.value = true
  error.value = ''
  cycle.value = null
  try {
    const response = await request(`/api/cycles/${uid}`)
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 404) throw new Error('Ciclo não encontrado.')
    if (!response.ok) throw new Error('Não foi possível carregar o ciclo.')
    cycle.value = (await response.json()).cycle
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o ciclo.'
  } finally {
    loading.value = false
  }
}

const date = (value: string) => new Date(value).toLocaleDateString('pt-BR')
const birth = (value: string) => new Date(`${value}T00:00`).toLocaleDateString('pt-BR')

watch(() => route.params.uid, (uid) => { if (typeof uid === 'string') load(uid) }, { immediate: true })
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">CICLO DO PACIENTE</span>
      <h2>{{ cycle?.patient.name ?? 'Ciclo' }}<span class="heading-dot">.</span></h2>
      <p class="subtitle">Ciclo compartilhado entre os terapeutas que acompanham o paciente.</p>
    </div>
    <RouterLink to="/consultorio" class="secondary-button">← Consultório</RouterLink>
  </div>
  <p v-if="loading" class="empty-state" role="status">Carregando...</p>
  <p v-else-if="error" class="error notice-error" role="alert">{{ error }}</p>
  <template v-else-if="cycle">
    <section class="content-card form-card">
      <h3>Dados do paciente</h3>
      <dl class="detail-list">
        <dt>Nome</dt><dd>{{ cycle.patient.name }}</dd>
        <dt>Nascimento</dt><dd>{{ birth(cycle.patient.birth_date) }}</dd>
        <dt>Responsável</dt><dd>{{ cycle.patient.guardian_name || '—' }}</dd>
        <dt>Telefone</dt><dd>{{ cycle.patient.phone || '—' }}</dd>
        <dt>E-mail</dt><dd>{{ cycle.patient.email || '—' }}</dd>
        <dt>Ciclo aberto em</dt><dd>{{ date(cycle.created_at) }}<template v-if="cycle.opened_by"> por {{ cycle.opened_by }}</template></dd>
      </dl>
    </section>
    <section class="content-card form-card">
      <h3>Ações</h3>
      <div class="option-grid">
        <button type="button" class="option-card" disabled>
          <strong>Preencher anamnese</strong>
          <small>Em breve: aplicar um modelo de anamnese a este paciente.</small>
        </button>
      </div>
    </section>
  </template>
</template>
