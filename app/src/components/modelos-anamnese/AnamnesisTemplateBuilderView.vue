<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { getCsrfToken, request } from '../../api'

const emit = defineEmits<{ 'session-expired': [] }>()

type FieldType = 'string' | 'textarea' | 'number' | 'date' | 'select' | 'scale'

interface BuilderField {
  key: number
  id?: string
  label: string
  tipo: FieldType
  obrigatorio: boolean
  placeholder: string
  opcoes: string
  min: number
  max: number
  condicional?: { campo: string; valor: string }
}
interface BuilderSection { key: number; titulo: string; campos: BuilderField[] }

const types: { value: FieldType; label: string }[] = [
  { value: 'string', label: 'Texto curto' },
  { value: 'textarea', label: 'Texto longo' },
  { value: 'number', label: 'Número' },
  { value: 'date', label: 'Data' },
  { value: 'select', label: 'Seleção (opções)' },
  { value: 'scale', label: 'Escala numérica' },
]

const route = useRoute()
const router = useRouter()
let counter = 0

const name = ref('')
const specialty = ref('')
const description = ref('')
const sections = ref<BuilderSection[]>([])
const baseUid = ref<string | null>(null)
const baseName = ref('')
const loading = ref(false)
const saving = ref(false)
const error = ref('')

function newField(): BuilderField {
  return { key: ++counter, label: '', tipo: 'string', obrigatorio: false, placeholder: '', opcoes: '', min: 0, max: 10 }
}

function newSection(): BuilderSection {
  return { key: ++counter, titulo: '', campos: [newField()] }
}

function move<T>(list: T[], index: number, delta: number) {
  const target = index + delta
  if (target < 0 || target >= list.length) return
  list.splice(target, 0, ...list.splice(index, 1))
}

function removeField(section: BuilderSection, index: number) {
  const [removed] = section.campos.splice(index, 1)
  if (!removed?.id) return
  for (const other of sections.value) {
    for (const field of other.campos) {
      if (field.condicional?.campo === removed.id) field.condicional = undefined
    }
  }
}

function labelOf(id: string) {
  for (const section of sections.value) {
    const found = section.campos.find((field) => field.id === id)
    if (found) return found.label || id
  }
  return id
}

interface ApiField {
  id: string
  label: string
  tipo: FieldType
  obrigatorio?: boolean
  placeholder?: string
  opcoes?: string[]
  min?: number
  max?: number
  condicional?: { campo: string; valor: string }
}

async function loadBase(uid: string) {
  loading.value = true
  try {
    const response = await request(`/api/anamnesis-templates/${uid}`)
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar o modelo base.')
    const { template } = await response.json()
    const schema = template.schema
    baseUid.value = template.uid
    baseName.value = template.name
    name.value = `${template.name} (cópia)`
    specialty.value = schema.especialidade ?? ''
    description.value = schema.descricao ?? ''
    sections.value = (schema.secoes as { titulo: string; campos: ApiField[] }[]).map((section) => ({
      key: ++counter,
      titulo: section.titulo,
      campos: section.campos.map((field) => ({
        key: ++counter,
        id: field.id,
        label: field.label,
        tipo: field.tipo,
        obrigatorio: Boolean(field.obrigatorio),
        placeholder: field.placeholder ?? '',
        opcoes: (field.opcoes ?? []).join('\n'),
        min: field.min ?? 0,
        max: field.max ?? 10,
        condicional: field.condicional,
      })),
    }))
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o modelo base.'
    sections.value = [newSection()]
  } finally {
    loading.value = false
  }
}

function payload() {
  return {
    nome: name.value.trim(),
    especialidade: specialty.value.trim() || null,
    descricao: description.value.trim() || null,
    source_uid: baseUid.value,
    secoes: sections.value.map((section) => ({
      titulo: section.titulo.trim(),
      campos: section.campos.map((field) => ({
        ...(field.id ? { id: field.id } : {}),
        label: field.label.trim(),
        tipo: field.tipo,
        obrigatorio: field.obrigatorio,
        placeholder: field.placeholder.trim() || null,
        ...(field.tipo === 'select' ? { opcoes: field.opcoes.split('\n').map((option) => option.trim()).filter(Boolean) } : {}),
        ...(field.tipo === 'scale' ? { min: field.min, max: field.max } : {}),
        ...(field.condicional ? { condicional: field.condicional } : {}),
      })),
    })),
  }
}

async function save() {
  saving.value = true
  error.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/anamnesis-templates', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify(payload()),
    })
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 422) {
      const data: { message?: string } = await response.json()
      throw new Error(data.message ? `Verifique os dados do modelo: ${data.message}` : 'Verifique os dados do modelo.')
    }
    if (!response.ok) throw new Error('Não foi possível salvar o modelo. Tente novamente.')
    const { template } = await response.json()
    await router.push(`/modelos-anamnese/${template.uid}`)
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar o modelo.'
  } finally {
    saving.value = false
  }
}

const base = route.query.base
if (typeof base === 'string' && /^[0-9a-f]{32}$/.test(base)) loadBase(base)
else sections.value = [newSection()]
</script>

<template>
  <div class="section-heading heading-row">
    <div>
      <span class="section-label">ANAMNESE</span>
      <h2>Novo modelo<span class="heading-dot">.</span></h2>
      <p class="subtitle">{{ baseName ? `Criado a partir de “${baseName}”. O modelo original não será alterado.` : 'Monte seu modelo por seções e perguntas.' }}</p>
    </div>
    <RouterLink to="/modelos-anamnese" class="secondary-button">← Voltar</RouterLink>
  </div>
  <p v-if="loading" class="empty-state" role="status">Carregando...</p>
  <form v-else @submit.prevent="save">
    <section class="content-card form-card">
      <h3>Dados do modelo</h3>
      <div class="field-grid">
        <div class="field">
          <label for="tpl-name">Nome do modelo</label>
          <input id="tpl-name" v-model="name" required maxlength="255" autocomplete="off" />
        </div>
        <div class="field">
          <label for="tpl-specialty">Especialidade<span class="optional"> (opcional)</span></label>
          <input id="tpl-specialty" v-model="specialty" maxlength="255" autocomplete="off" />
        </div>
        <div class="field field-full">
          <label for="tpl-description">Descrição<span class="optional"> (opcional)</span></label>
          <input id="tpl-description" v-model="description" maxlength="1000" autocomplete="off" />
        </div>
      </div>
    </section>

    <section v-for="(section, si) in sections" :key="section.key" class="content-card form-card builder-section">
      <div class="builder-head">
        <h3>Seção {{ si + 1 }}</h3>
        <div class="builder-tools">
          <button type="button" class="tool-button" :disabled="si === 0" title="Mover para cima" @click="move(sections, si, -1)">↑</button>
          <button type="button" class="tool-button" :disabled="si === sections.length - 1" title="Mover para baixo" @click="move(sections, si, 1)">↓</button>
          <button type="button" class="tool-button danger" :disabled="sections.length === 1" title="Remover seção" @click="sections.splice(si, 1)">✕</button>
        </div>
      </div>
      <label :for="`sec-${section.key}`">Título da seção</label>
      <input :id="`sec-${section.key}`" v-model="section.titulo" required maxlength="255" autocomplete="off" placeholder="Ex.: 1. Identificação" />

      <div v-for="(field, fi) in section.campos" :key="field.key" class="builder-field">
        <div class="builder-head">
          <strong>Pergunta {{ fi + 1 }}</strong>
          <div class="builder-tools">
            <button type="button" class="tool-button" :disabled="fi === 0" title="Mover para cima" @click="move(section.campos, fi, -1)">↑</button>
            <button type="button" class="tool-button" :disabled="fi === section.campos.length - 1" title="Mover para baixo" @click="move(section.campos, fi, 1)">↓</button>
            <button type="button" class="tool-button danger" :disabled="section.campos.length === 1" title="Remover pergunta" @click="removeField(section, fi)">✕</button>
          </div>
        </div>
        <div class="field-grid">
          <div class="field">
            <label :for="`lb-${field.key}`">Pergunta</label>
            <input :id="`lb-${field.key}`" v-model="field.label" required maxlength="500" autocomplete="off" />
          </div>
          <div class="field">
            <label :for="`tp-${field.key}`">Tipo de resposta</label>
            <select :id="`tp-${field.key}`" v-model="field.tipo">
              <option v-for="type in types" :key="type.value" :value="type.value">{{ type.label }}</option>
            </select>
          </div>
          <div v-if="field.tipo === 'select'" class="field field-full">
            <label :for="`op-${field.key}`">Opções (uma por linha)</label>
            <textarea :id="`op-${field.key}`" v-model="field.opcoes" rows="4" required />
          </div>
          <template v-if="field.tipo === 'scale'">
            <div class="field">
              <label :for="`mn-${field.key}`">Valor mínimo</label>
              <input :id="`mn-${field.key}`" v-model.number="field.min" type="number" min="0" max="99" required />
            </div>
            <div class="field">
              <label :for="`mx-${field.key}`">Valor máximo</label>
              <input :id="`mx-${field.key}`" v-model.number="field.max" type="number" min="1" max="100" required />
            </div>
          </template>
          <div v-if="field.tipo === 'string' || field.tipo === 'textarea' || field.tipo === 'number'" class="field">
            <label :for="`ph-${field.key}`">Texto de ajuda<span class="optional"> (opcional)</span></label>
            <input :id="`ph-${field.key}`" v-model="field.placeholder" maxlength="255" autocomplete="off" />
          </div>
          <div class="field">
            <label class="check-label"><input v-model="field.obrigatorio" type="checkbox" /> Resposta obrigatória</label>
          </div>
        </div>
        <p v-if="field.condicional" class="condition-note">
          Aparece somente quando “{{ labelOf(field.condicional.campo) }}” = “{{ field.condicional.valor }}”.
          <button type="button" class="text-button" @click="field.condicional = undefined">Remover condição</button>
        </p>
      </div>
      <button type="button" class="secondary-button add-button" @click="section.campos.push(newField())">+ Adicionar pergunta</button>
    </section>

    <button type="button" class="secondary-button" @click="sections.push(newSection())">+ Adicionar seção</button>
    <p v-if="error" class="error notice-error" role="alert">{{ error }}</p>
    <div class="builder-actions">
      <RouterLink to="/modelos-anamnese" class="secondary-button">Cancelar</RouterLink>
      <button type="submit" class="action-button" :disabled="saving">{{ saving ? 'Salvando...' : 'Salvar modelo' }}</button>
    </div>
  </form>
</template>
