<script setup lang="ts">
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

interface TemplateField {
  id: string
  label: string
  tipo: string
  obrigatorio?: boolean
  placeholder?: string
  opcoes?: string[]
  min?: number
  max?: number
  condicional?: { campo: string; valor: string }
}
interface Section { id: string; titulo: string; campos: TemplateField[] }
interface Template {
  uid: string
  name: string
  specialty: string | null
  version: number
  schema: { descricao?: string; secoes: Section[] }
}

const route = useRoute()
const template = ref<Template | null>(null)
const answers = ref<Record<string, string>>({})
const loading = ref(true)
const error = ref('')

function visible(field: TemplateField) {
  return !field.condicional || answers.value[field.condicional.campo] === field.condicional.valor
}

async function load(uid: string) {
  loading.value = true
  error.value = ''
  template.value = null
  answers.value = {}
  try {
    const response = await request(`/api/anamnesis-templates/${uid}`)
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 404) throw new Error('Modelo não encontrado.')
    if (!response.ok) throw new Error('Não foi possível carregar o modelo.')
    template.value = (await response.json()).template
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o modelo.'
  } finally {
    loading.value = false
  }
}

watch(() => route.params.uid, (uid) => { if (typeof uid === 'string') load(uid) }, { immediate: true })
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">PRÉ-VISUALIZAÇÃO</span>
      <h2>{{ template?.name ?? 'Modelo de anamnese' }}<span class="heading-dot">.</span></h2>
      <p class="subtitle">{{ template?.schema.descricao ?? 'Visualização do modelo.' }}</p>
    </div>
    <RouterLink to="/modelos-anamnese" class="secondary-button">← Voltar</RouterLink>
  </div>
  <p v-if="loading" class="empty-state" role="status">Carregando...</p>
  <p v-else-if="error" class="error notice-error" role="alert">{{ error }}</p>
  <template v-else-if="template">
    <p class="notice-success" role="status">Pré-visualização: nada do que for preenchido aqui é salvo. Versão {{ template.version }}.</p>
    <section v-for="section in template.schema.secoes" :key="section.id" class="content-card form-card">
      <h3>{{ section.titulo }}</h3>
      <form class="field-grid" @submit.prevent>
        <template v-for="field in section.campos" :key="field.id">
          <div v-if="visible(field)" class="field" :class="{ 'field-full': field.tipo === 'scale' }">
            <label :for="`pv-${field.id}`">{{ field.label }}<span v-if="!field.obrigatorio" class="optional"> (opcional)</span></label>
            <textarea v-if="field.tipo === 'textarea'" :id="`pv-${field.id}`" v-model="answers[field.id]" rows="3" :placeholder="field.placeholder" />
            <select v-else-if="field.tipo === 'select'" :id="`pv-${field.id}`" v-model="answers[field.id]">
              <option value="">Selecione</option>
              <option v-for="option in field.opcoes" :key="option" :value="option">{{ option }}</option>
            </select>
            <div v-else-if="field.tipo === 'scale'" class="scale-field">
              <input :id="`pv-${field.id}`" v-model="answers[field.id]" type="range" :min="field.min ?? 0" :max="field.max ?? 10" />
              <output>{{ answers[field.id] ?? '—' }}</output>
            </div>
            <input v-else :id="`pv-${field.id}`" v-model="answers[field.id]" :type="field.tipo === 'string' ? 'text' : field.tipo" :placeholder="field.placeholder" />
          </div>
        </template>
      </form>
    </section>
  </template>
</template>
