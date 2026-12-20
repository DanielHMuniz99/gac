<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { getCsrfToken, request } from '../api'

export interface Field {
  key: string
  label: string
  type?: 'text' | 'email' | 'password' | 'date' | 'tel' | 'select' | 'number'
  placeholder?: string
  required?: boolean
  minlength?: number
  min?: number
  step?: string
  maxlength?: number
  autocomplete?: string
  section?: string
  options?: Array<{ value: string; label: string }>
  defaultValue?: string
  disabled?: boolean
  submit?: boolean
}

export interface FieldSection {
  key: string
  title: string
}

export interface Column {
  key: string
  label: string
  format?: 'text' | 'date' | 'status' | 'duration' | 'currency'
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
  sections?: FieldSection[]
  fieldErrors?: Record<string, string>
  readonly?: boolean
  createPath?: string
  listPath?: string
  actions?: RowAction[]
  rowKey?: string
  detailPath?: string
  detailIcon?: string
  detailTitle?: string
}

type Row = Record<string, string | number | boolean | null>

const props = defineProps<{ config: ResourceConfig }>()
const emit = defineEmits<{ 'session-expired': [] }>()
const route = useRoute()
const router = useRouter()

const rows = ref<Row[]>([])
const form = ref<Record<string, string>>({})
const loading = ref(true)
const saving = ref(false)
const showForm = ref(false)
const error = ref('')
const success = ref('')
const isCreateRoute = computed(() => Boolean(props.config.createPath && route.path === props.config.createPath))

function resetForm() {
  form.value = Object.fromEntries(props.config.fields.map((field) => [field.key, field.defaultValue ?? '']))
}

function networkMessage(cause: unknown, fallback: string) {
  return cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : fallback
}

function display(row: Row, column: Column) {
  const value = row[column.key]
  if (column.format === 'status') return value ? 'Ativo' : 'Inativo'
  if (value === null || value === '') return '—'
  if (column.format === 'duration') return `${value} min`
  if (column.format === 'currency') return Number(value).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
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
      props.config.fields.filter((field) => field.submit !== false).map((field) => {
        const rawValue = form.value[field.key] ?? ''
        const value = field.type === 'password' ? String(rawValue) : String(rawValue).trim()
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
    if (isCreateRoute.value && props.config.listPath) await router.push(props.config.listPath)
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
  if (isCreateRoute.value && props.config.listPath) void router.push(props.config.listPath)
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
    <RouterLink v-if="config.createPath && !isCreateRoute" :to="config.createPath" class="action-button">{{ config.newLabel }}</RouterLink>
    <button v-else-if="!config.createPath && !config.readonly" class="action-button" type="button" @click="toggleForm">{{ showForm ? 'Fechar' : config.newLabel }}</button>
  </div>
  <p v-if="error" class="error notice-error" role="alert">{{ error }}</p>
  <p v-if="success" class="notice-success" role="status">{{ success }}</p>
  <section v-if="(isCreateRoute || showForm) && !config.readonly" class="content-card form-card">
    <h3>{{ config.formTitle }}</h3>
    <p>{{ config.formSubtitle }}</p>
    <form @submit.prevent="submit">
      <template v-for="section in config.sections" :key="section.key">
        <fieldset class="resource-field-section">
          <legend>{{ section.title }}</legend>
          <template v-for="field in config.fields.filter((item) => item.section === section.key)" :key="field.key">
            <label :for="`field-${field.key}`">{{ field.label }}<span v-if="!field.required" class="optional"> (opcional)</span></label>
            <select v-if="field.type === 'select'" :id="`field-${field.key}`" v-model="form[field.key]" :required="field.required" :disabled="field.disabled">
              <option value="" disabled>{{ field.placeholder ?? 'Selecione' }}</option>
              <option v-for="option in field.options ?? []" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
            <input
              v-else
              :id="`field-${field.key}`"
              v-model="form[field.key]"
              :type="field.type ?? 'text'"
              :required="field.required"
              :minlength="field.minlength"
              :min="field.min"
              :step="field.step"
              :maxlength="field.maxlength ?? 255"
              :autocomplete="field.autocomplete ?? 'off'"
              :placeholder="field.placeholder"
              :disabled="field.disabled"
            />
          </template>
        </fieldset>
      </template>
      <template v-if="!config.sections" v-for="field in config.fields" :key="field.key">
        <label :for="`field-${field.key}`">{{ field.label }}<span v-if="!field.required" class="optional"> (opcional)</span></label>
        <select v-if="field.type === 'select'" :id="`field-${field.key}`" v-model="form[field.key]" :required="field.required" :disabled="field.disabled">
          <option value="" disabled>{{ field.placeholder ?? 'Selecione' }}</option>
          <option v-for="option in field.options ?? []" :key="option.value" :value="option.value">{{ option.label }}</option>
        </select>
        <input
          v-else
          :id="`field-${field.key}`"
          v-model="form[field.key]"
          :type="field.type ?? 'text'"
          :required="field.required"
          :minlength="field.minlength"
          :min="field.min"
          :step="field.step"
          :maxlength="field.maxlength ?? 255"
          :autocomplete="field.autocomplete ?? 'off'"
          :placeholder="field.placeholder"
          :disabled="field.disabled"
        />
      </template>
      <div class="form-actions">
        <button type="button" class="secondary-button" :disabled="saving" @click="cancel">Cancelar</button>
        <button type="submit" class="action-button" :disabled="saving">{{ saving ? 'Salvando...' : config.submitLabel }}</button>
      </div>
    </form>
  </section>
  <section v-if="!isCreateRoute" class="content-card list-card" aria-labelledby="list-title">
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
