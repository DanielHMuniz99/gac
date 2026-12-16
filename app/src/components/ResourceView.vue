<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { getCsrfToken, request } from '../api'

export interface Field {
  key: string
  label: string
  type?: 'text' | 'email' | 'password' | 'date' | 'tel'
  placeholder?: string
  required?: boolean
  minlength?: number
  maxlength?: number
  autocomplete?: string
}

export interface Column {
  key: string
  label: string
  format?: 'text' | 'date' | 'status'
  map?: Record<string, string>
}

export interface RowAction {
  icon: string
  title: string
  to: (row: Record<string, string | number | boolean | null>) => string
}

export interface ResourceConfig {
  eyebrow: string
  title: string
  subtitle: string
  newLabel: string
  formTitle: string
  formSubtitle: string
  submitLabel: string
  listTitle: string
  listSubtitle: string
  emptyMessage: string
  successMessage: string
  endpoint: string
  listKey: string
  fields: Field[]
  columns: Column[]
  fieldErrors?: Record<string, string>
  readonly?: boolean
  createPath?: string
  actions?: RowAction[]
  rowKey?: string
  detailPath?: string
  detailIcon?: string
  detailTitle?: string
}

type Row = Record<string, string | number | boolean | null>

const props = defineProps<{ config: ResourceConfig }>()
const emit = defineEmits<{ 'session-expired': [] }>()

const rows = ref<Row[]>([])
const form = ref<Record<string, string>>({})
const loading = ref(true)
const saving = ref(false)
const showForm = ref(false)
const error = ref('')
const success = ref('')

function resetForm() {
  form.value = Object.fromEntries(props.config.fields.map((field) => [field.key, '']))
}

function networkMessage(cause: unknown, fallback: string) {
  return cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : fallback
}

function display(row: Row, column: Column) {
  const value = row[column.key]
  if (column.format === 'status') return value ? 'Ativo' : 'Inativo'
  if (value === null || value === '') return '—'
  if (column.map) return column.map[String(value)] ?? String(value)
  if (column.format === 'date') return String(value).split('-').reverse().join('/')
  return String(value)
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const response = await request(props.config.endpoint)
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Você não tem permissão para acessar esta área.')
    if (!response.ok) throw new Error('Não foi possível carregar a lista.')
    const data: Record<string, Row[]> = await response.json()
    rows.value = data[props.config.listKey] ?? []
  } catch (cause) {
    error.value = networkMessage(cause, 'Não foi possível carregar a lista.')
  } finally {
    loading.value = false
  }
}

async function submit() {
  saving.value = true
  error.value = ''
  success.value = ''
  try {
    const body = Object.fromEntries(
      props.config.fields.map((field) => {
        const value = field.type === 'password' ? form.value[field.key] ?? '' : (form.value[field.key] ?? '').trim()
        return [field.key, value === '' && !field.required ? null : value]
      }),
    )
    const token = await getCsrfToken()
    const response = await request(props.config.endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(body),
    })
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Você não tem permissão para realizar esta ação.')
    if (response.status === 422) {
      const data: { errors?: Record<string, string[]> } = await response.json()
      const field = Object.keys(data.errors ?? {})[0]
      throw new Error((field && props.config.fieldErrors?.[field]) || 'Verifique os dados informados e tente novamente.')
    }
    if (!response.ok) throw new Error('Não foi possível salvar. Tente novamente.')
    resetForm()
    showForm.value = false
    await load()
    if (!error.value) success.value = props.config.successMessage
  } catch (cause) {
    error.value = networkMessage(cause, 'Não foi possível salvar.')
  } finally {
    saving.value = false
  }
}

function toggleForm() {
  showForm.value = !showForm.value
  error.value = ''
  success.value = ''
}

function cancel() {
  resetForm()
  showForm.value = false
}

resetForm()
onMounted(load)
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">{{ config.eyebrow }}</span>
      <h2>{{ config.title }}<span class="heading-dot">.</span></h2>
      <p class="subtitle">{{ config.subtitle }}</p>
    </div>
    <RouterLink v-if="config.createPath" :to="config.createPath" class="action-button">{{ config.newLabel }}</RouterLink>
    <button v-else-if="!config.readonly" class="action-button" type="button" @click="toggleForm">{{ showForm ? 'Fechar' : config.newLabel }}</button>
  </div>
  <p v-if="error" class="error notice-error" role="alert">{{ error }}</p>
  <p v-if="success" class="notice-success" role="status">{{ success }}</p>
  <section v-if="showForm && !config.readonly" class="content-card form-card">
    <h3>{{ config.formTitle }}</h3>
    <p>{{ config.formSubtitle }}</p>
    <form @submit.prevent="submit">
      <template v-for="field in config.fields" :key="field.key">
        <label :for="`field-${field.key}`">{{ field.label }}<span v-if="!field.required" class="optional"> (opcional)</span></label>
        <input
          :id="`field-${field.key}`"
          v-model="form[field.key]"
          :type="field.type ?? 'text'"
          :required="field.required"
          :minlength="field.minlength"
          :maxlength="field.maxlength ?? 255"
          :autocomplete="field.autocomplete ?? 'off'"
          :placeholder="field.placeholder"
        />
      </template>
      <div class="form-actions">
        <button type="button" class="secondary-button" :disabled="saving" @click="cancel">Cancelar</button>
        <button type="submit" class="action-button" :disabled="saving">{{ saving ? 'Salvando...' : config.submitLabel }}</button>
      </div>
    </form>
  </section>
  <section class="content-card list-card" aria-labelledby="list-title">
    <div class="list-heading"><div><h3 id="list-title">{{ config.listTitle }}</h3><p>{{ config.listSubtitle }}</p></div></div>
    <p v-if="loading" class="empty-state" role="status">Carregando...</p>
    <div v-else-if="error && !rows.length" class="empty-state"><p>Não foi possível carregar a lista.</p><button class="text-button" type="button" @click="load">Tentar novamente</button></div>
    <p v-else-if="!rows.length" class="empty-state">{{ config.emptyMessage }}</p>
    <div v-else class="table-wrap">
      <table>
        <thead><tr><th v-for="column in config.columns" :key="column.key">{{ column.label }}</th><th v-if="config.detailPath || config.actions" class="actions-cell"><span class="sr-only">Detalhes</span></th></tr></thead>
        <tbody>
          <tr v-for="row in rows" :key="String(row[config.rowKey ?? 'id'])">
            <td v-for="column in config.columns" :key="column.key">
              <span v-if="column.format === 'status'" class="status-badge">{{ display(row, column) }}</span>
              <template v-else>{{ display(row, column) }}</template>
            </td>
            <td v-if="config.detailPath || config.actions" class="actions-cell">
              <RouterLink v-for="action in config.actions" :key="action.title" :to="action.to(row)" class="icon-link" :title="action.title" :aria-label="action.title">{{ action.icon }}</RouterLink>
              <RouterLink v-if="config.detailPath" :to="`${config.detailPath}/${row[config.rowKey ?? 'id']}`" class="icon-link" :title="config.detailTitle ?? 'Ver detalhes'" :aria-label="config.detailTitle ?? 'Ver detalhes'">{{ config.detailIcon ?? '⚙' }}</RouterLink>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>
