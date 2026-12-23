<script setup lang="ts">
import { inject, onBeforeUnmount, onMounted, ref } from 'vue'
import { useDropZone } from '@vueuse/core'
import { getCsrfToken, request } from '../../api'
import { appearanceKey, type TenantAppearance } from '../../appearance'

const emit = defineEmits<{ 'session-expired': [] }>()
const injectedAppearance = inject(appearanceKey)
if (!injectedAppearance) throw new Error('Configurações da empresa indisponíveis.')
const appearance = injectedAppearance

const title = ref(appearance.value.browser_title ?? '')
const color = ref(appearance.value.primary_color)
const message = ref(appearance.value.login_message ?? '')
const logo = ref<File | null>(null)
const preview = ref('')
const removeLogo = ref(false)
const fileInput = ref<HTMLInputElement | null>(null)
const logoDropZone = ref<HTMLButtonElement | null>(null)
const logoError = ref('')
const busy = ref(false)
const error = ref('')
const success = ref('')
const weekDays = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado']
const restrictToBusinessHours = ref(false)
const businessHours = ref<Array<{ day_of_week: number; starts_at: string; ends_at: string }>>([])
const scheduleBusy = ref(false)
const scheduleError = ref('')
const scheduleSuccess = ref('')
const holidayMode = ref<'block' | 'confirm'>('block')
const holidays = ref<Array<{ date: string; name: string; behavior: 'block' | 'allow' | 'confirm' }>>([])
const calendarBusy = ref(false)
const calendarError = ref('')
const calendarSuccess = ref('')
const tabs = [
  { id: 'appearance', label: 'Aparência e acesso' },
  { id: 'hours', label: 'Expediente' },
  { id: 'holidays', label: 'Feriados e datas especiais' },
] as const
type SettingsTab = typeof tabs[number]['id']
const activeTab = ref<SettingsTab>('appearance')

function navigateTabs(event: KeyboardEvent, index: number) {
  let nextIndex: number
  if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length
  else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length
  else if (event.key === 'Home') nextIndex = 0
  else if (event.key === 'End') nextIndex = tabs.length - 1
  else return
  event.preventDefault()
  const next = tabs[nextIndex]
  if (!next) return
  activeTab.value = next.id
  document.getElementById(`settings-tab-${next.id}`)?.focus()
}

async function loadBusinessHours() {
  try {
    const response = await request('/api/settings/business-hours')
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar o expediente da clínica.')
    const data = await response.json()
    restrictToBusinessHours.value = data.restrict_to_business_hours
    businessHours.value = data.hours
  } catch (cause) {
    scheduleError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o expediente.'
  }
}

function addBusinessHour(day: number) {
  businessHours.value.push({ day_of_week: day, starts_at: '', ends_at: '' })
}

async function saveBusinessHours() {
  scheduleBusy.value = true
  scheduleError.value = ''
  scheduleSuccess.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/settings/business-hours', {
      method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ restrict_to_business_hours: restrictToBusinessHours.value, hours: businessHours.value }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Confira as faixas de horário e tente novamente.')
    restrictToBusinessHours.value = data.restrict_to_business_hours
    businessHours.value = data.hours
    scheduleSuccess.value = 'Expediente da clínica salvo.'
  } catch (cause) {
    scheduleError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar o expediente.'
  } finally { scheduleBusy.value = false }
}

async function loadCalendarHolidays() {
  calendarError.value = ''
  try {
    const response = await request('/api/settings/calendar-holidays')
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error('Não foi possível carregar o calendário de feriados.')
    const data = await response.json()
    holidayMode.value = data.holiday_mode
    holidays.value = data.holidays
  } catch (cause) {
    calendarError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível carregar o calendário.'
  }
}

function addHoliday() {
  holidays.value.push({ date: '', name: '', behavior: 'block' })
}

async function saveCalendarHolidays() {
  calendarBusy.value = true
  calendarError.value = ''
  calendarSuccess.value = ''
  try {
    const token = await getCsrfToken()
    const response = await request('/api/settings/calendar-holidays', {
      method: 'PUT', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
      body: JSON.stringify({ holiday_mode: holidayMode.value, holidays: holidays.value }),
    })
    const data = await response.json().catch(() => ({}))
    if (response.status === 401) { emit('session-expired'); return }
    if (!response.ok) throw new Error(data.message || 'Confira as datas do calendário e tente novamente.')
    holidays.value = data.holidays
    holidayMode.value = data.holiday_mode
    calendarSuccess.value = 'Calendário de feriados salvo.'
  } catch (cause) {
    calendarError.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar o calendário.'
  } finally { calendarBusy.value = false }
}

onMounted(() => { void loadBusinessHours(); void loadCalendarHolidays() })

function selectLogo(files: File[] | null) {
  if (!files?.length || busy.value) return
  logoError.value = ''
  success.value = ''
  if (files.length !== 1) {
    logoError.value = 'Selecione apenas uma imagem. A seleção anterior foi mantida.'
    return
  }
  const file = files[0]!
  if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size === 0 || file.size > 1024 * 1024) {
    logoError.value = 'Envie uma imagem PNG, JPG ou WebP de até 1 MB. A seleção anterior foi mantida.'
    return
  }
  if (preview.value) URL.revokeObjectURL(preview.value)
  logo.value = file
  preview.value = URL.createObjectURL(file)
  removeLogo.value = false
}

function chooseLogo(event: Event) {
  const input = event.target as HTMLInputElement
  selectLogo(input.files ? Array.from(input.files) : null)
  input.value = ''
}

function clearLogo() {
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = ''
  logo.value = null
  if (fileInput.value) fileInput.value.value = ''
  removeLogo.value = true
  logoError.value = ''
  success.value = ''
}

const { isOverDropZone } = useDropZone(logoDropZone, { onDrop: selectLogo, preventDefaultForUnhandled: true })

onBeforeUnmount(() => {
  if (preview.value) URL.revokeObjectURL(preview.value)
})

async function save() {
  if (logoError.value) return
  busy.value = true
  error.value = ''
  success.value = ''
  try {
    const token = await getCsrfToken()
    const body = new FormData()
    body.append('browser_title', title.value.trim())
    body.append('primary_color', color.value ?? '')
    body.append('login_message', message.value.trim())
    body.append('remove_logo', removeLogo.value ? '1' : '0')
    if (logo.value) body.append('logo', logo.value)
    const response = await request('/api/settings/appearance', {
      method: 'POST',
      headers: { 'X-CSRF-TOKEN': token },
      body,
    })
    if (response.status === 401) { emit('session-expired'); return }
    if (response.status === 403) throw new Error('Somente o administrador da empresa pode alterar essas configurações.')
    if (response.status === 422) {
      const data: { errors?: Record<string, string[]> } = await response.json()
      if (data.errors?.logo) throw new Error('Envie uma imagem PNG, JPG ou WebP de até 1 MB.')
      throw new Error('Verifique o título, a mensagem e a cor informados.')
    }
    if (!response.ok) throw new Error('Não foi possível salvar as configurações. Tente novamente.')
    const data: { appearance: TenantAppearance } = await response.json()
    appearance.value = {
      ...data.appearance,
      logo_url: data.appearance.logo_url ? `${data.appearance.logo_url}?v=${Date.now()}` : null,
    }
    title.value = data.appearance.browser_title ?? ''
    color.value = data.appearance.primary_color
    message.value = data.appearance.login_message ?? ''
    if (preview.value) URL.revokeObjectURL(preview.value)
    preview.value = ''
    logo.value = null
    removeLogo.value = false
    if (fileInput.value) fileInput.value.value = ''
    success.value = 'Configurações salvas com sucesso.'
  } catch (cause) {
    error.value = cause instanceof TypeError ? 'Não foi possível conectar à API.' : cause instanceof Error ? cause.message : 'Não foi possível salvar as configurações.'
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section>
    <span class="section-label">EMPRESA</span>
    <h2>Configurações<span class="heading-dot">.</span></h2>
    <p class="subtitle">Organize a identidade da empresa e as regras da agenda.</p>

    <div class="settings-workspace content-card">
      <nav class="settings-tabs" role="tablist" aria-label="Configurações da empresa">
        <button
          v-for="(tab, index) in tabs"
          :id="`settings-tab-${tab.id}`"
          :key="tab.id"
          type="button"
          role="tab"
          :class="{ active: activeTab === tab.id }"
          :aria-selected="activeTab === tab.id"
          :aria-controls="`settings-panel-${tab.id}`"
          :tabindex="activeTab === tab.id ? 0 : -1"
          @click="activeTab = tab.id"
          @keydown="navigateTabs($event, index)"
        >{{ tab.label }}</button>
      </nav>
      <div v-if="(scheduleError && activeTab !== 'hours') || (calendarError && activeTab !== 'holidays')" class="settings-alerts">
        <p v-if="scheduleError && activeTab !== 'hours'" class="error" role="alert">{{ scheduleError }} <button type="button" class="text-button" @click="activeTab = 'hours'">Ver expediente</button></p>
        <p v-if="calendarError && activeTab !== 'holidays'" class="error" role="alert">{{ calendarError }} <button type="button" class="text-button" @click="activeTab = 'holidays'">Ver feriados</button></p>
      </div>
    <section v-show="activeTab === 'appearance'" id="settings-panel-appearance" class="settings-panel form-card" role="tabpanel" aria-labelledby="settings-tab-appearance" tabindex="0">
      <header class="settings-panel-heading">
        <div><h3>Aparência e acesso</h3><p>Personalize a identidade visual e a apresentação da empresa.</p></div>
      </header>
    <form class="appearance-form" @submit.prevent="save">
      <label for="browser-title">Título da aba</label>
      <input id="browser-title" v-model="title" type="text" maxlength="100" placeholder="Nome da empresa" />
      <p class="appearance-help">Deixe vazio para usar o nome da empresa.</p>

      <label for="primary-color">Cor principal</label>
      <div class="appearance-color">
        <input id="primary-color" type="color" :value="color || '#285d43'" @input="color = ($event.target as HTMLInputElement).value" />
        <span>{{ color || 'Cor padrão' }}</span>
        <button type="button" class="secondary-button" @click="color = null">Usar cor padrão</button>
      </div>
      <p class="appearance-help">Os tons secundários são gerados automaticamente a partir da cor principal.</p>

      <label for="login-message">Mensagem na tela de acesso</label>
      <textarea id="login-message" v-model="message" maxlength="255" rows="3" placeholder="Mensagem padrão da plataforma"></textarea>
      <p class="appearance-help">Opcional; aparece na apresentação da tela de login.</p>

      <label id="logo-label" for="logo">Logo da empresa</label>
      <input id="logo" ref="fileInput" class="logo-input" type="file" accept="image/png,image/jpeg,image/webp" tabindex="-1" aria-hidden="true" :disabled="busy" @change="chooseLogo" />
      <button
        ref="logoDropZone"
        type="button"
        class="logo-dropzone"
        :class="{ 'logo-dropzone-over': isOverDropZone, 'logo-dropzone-error': logoError }"
        :disabled="busy"
        aria-labelledby="logo-label logo-dropzone-title"
        :aria-describedby="logoError ? 'logo-help logo-error' : 'logo-help'"
        @click="fileInput?.click()"
      >
        <span v-if="preview || (!removeLogo && appearance?.logo_url)" class="logo-thumbnail">
          <img :src="preview || appearance?.logo_url || ''" alt="" />
        </span>
        <span v-else class="logo-upload-icon" aria-hidden="true">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4m-4 4 4-4 4 4M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2" /></svg>
        </span>
        <span class="logo-dropzone-copy">
          <strong id="logo-dropzone-title">{{ logo ? 'Trocar imagem selecionada' : (!removeLogo && appearance?.logo_url) ? 'Trocar logo da empresa' : 'Escolher imagem' }}</strong>
          <span>{{ logo ? logo.name : 'Clique ou arraste uma imagem até aqui' }}</span>
          <small id="logo-help">PNG, JPG ou WebP · até 1 MB</small>
        </span>
      </button>
      <p v-if="logoError" id="logo-error" class="error logo-error" role="alert">{{ logoError }} <button type="button" class="text-button" @click="logoError = ''">Descartar arquivo inválido</button></p>
      <button v-if="preview || (!removeLogo && appearance?.logo_url)" type="button" class="secondary-button" :disabled="busy" @click="clearLogo">Remover logo</button>
      <p v-if="removeLogo" class="appearance-help">A logo será removida ao salvar.</p>

      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>
      <div class="settings-actions"><button type="submit" class="action-button" :disabled="busy || Boolean(logoError)">{{ busy ? 'Salvando...' : 'Salvar configurações' }}</button></div>
    </form>
    </section>
    <section v-show="activeTab === 'hours'" id="settings-panel-hours" class="settings-panel form-card" role="tabpanel" aria-labelledby="settings-tab-hours" tabindex="0">
      <header class="settings-panel-heading">
        <div><h3 id="business-hours-title">Expediente da clínica</h3><p>Cadastre uma ou mais faixas por dia. O expediente só limita a agenda dos profissionais quando a opção abaixo estiver ativada.</p></div>
      </header>
      <label class="business-hours-toggle"><input v-model="restrictToBusinessHours" type="checkbox" /> Restringir atendimentos ao expediente da clínica</label>
      <div class="business-hours-days">
        <section v-for="(day, dayIndex) in weekDays" :key="day" class="business-hours-day">
          <header><h4>{{ day }}</h4><button type="button" class="text-button" @click="addBusinessHour(dayIndex)">+ Adicionar faixa</button></header>
          <p v-if="!businessHours.some((item) => item.day_of_week === dayIndex)" class="availability-empty">Sem expediente configurado</p>
          <div v-for="(hour, index) in businessHours.filter((item) => item.day_of_week === dayIndex)" :key="index" class="business-hour-row">
            <label>Início<input v-model="hour.starts_at" type="time" required /></label>
            <label>Fim<input v-model="hour.ends_at" type="time" required /></label>
            <button type="button" class="secondary-button" @click="businessHours.splice(businessHours.indexOf(hour), 1)">Remover</button>
          </div>
        </section>
      </div>
      <p v-if="scheduleError" class="error" role="alert">{{ scheduleError }}</p>
      <p v-if="scheduleSuccess" class="notice notice-success" role="status">{{ scheduleSuccess }}</p>
      <div class="settings-actions"><button type="button" class="action-button" :disabled="scheduleBusy" @click="saveBusinessHours">{{ scheduleBusy ? 'Salvando...' : 'Salvar expediente' }}</button></div>
    </section>
    <section v-show="activeTab === 'holidays'" id="settings-panel-holidays" class="settings-panel form-card" role="tabpanel" aria-labelledby="settings-tab-holidays" tabindex="0">
      <header class="settings-panel-heading">
        <div><h3 id="calendar-holidays-title">Feriados e datas especiais</h3><p>O calendário considera as datas padrão e móveis da agenda. Você pode permitir atendimento ou definir datas próprias e seu comportamento.</p></div>
      </header>
      <label for="holiday-mode">Comportamento padrão das datas da agenda</label>
      <select id="holiday-mode" v-model="holidayMode"><option value="block">Bloquear horários</option><option value="confirm">Permitir com aviso</option></select>
      <div class="holiday-list">
        <div v-for="(holiday, index) in holidays" :key="index" class="holiday-row">
          <label>Data<input v-model="holiday.date" type="date" required /></label>
          <label>Nome<input v-model="holiday.name" type="text" maxlength="120" required placeholder="Nome da data" /></label>
          <label>Comportamento<select v-model="holiday.behavior"><option value="block">Bloquear</option><option value="confirm">Permitir com aviso</option><option value="allow">Permitir normalmente</option></select></label>
          <button type="button" class="secondary-button" :aria-label="`Remover ${holiday.name || 'data especial'}`" @click="holidays.splice(index, 1)">Remover</button>
        </div>
      </div>
      <button type="button" class="secondary-button holiday-add" @click="addHoliday">+ Adicionar data especial</button>
      <p class="appearance-help">Uma configuração nesta lista substitui o comportamento padrão para aquela data.</p>
      <p v-if="calendarError" class="error" role="alert">{{ calendarError }}</p>
      <p v-if="calendarSuccess" class="notice notice-success" role="status">{{ calendarSuccess }}</p>
      <div class="settings-actions"><button type="button" class="action-button" :disabled="calendarBusy" @click="saveCalendarHolidays">{{ calendarBusy ? 'Salvando...' : 'Salvar calendário' }}</button></div>
    </section>
    </div>
  </section>
</template>

<style scoped>
.settings-workspace { max-width: 1100px; overflow: hidden; }
.settings-tabs { display: flex; gap: 6px; padding: 12px 18px 0; border-bottom: 1px solid var(--tenant-border, #e5ece6); overflow-x: auto; }
.settings-tabs button { flex-shrink: 0; padding: 13px 14px; border: 0; border-bottom: 2px solid transparent; background: transparent; color: var(--tenant-muted, #718379); font-size: 13px; font-weight: 650; }
.settings-tabs button.active { border-bottom-color: var(--tenant-ink, #285d43); color: var(--tenant-ink, #285d43); }
.settings-tabs button:focus-visible { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: -3px; }
.settings-alerts { padding: 18px 26px 0; }
.settings-alerts p.error { color: #a13838; }
.settings-alerts .text-button { margin: 0 0 0 4px; }
.settings-panel { min-width: 0; }
.settings-panel-heading { margin-bottom: 20px; }
.settings-panel-heading h3 { margin: 0 0 5px; }
.settings-panel-heading p { max-width: 700px; }
.settings-panel .appearance-form { max-width: none; }
.settings-panel .appearance-form .action-button { margin-top: 0; }
.settings-actions { display: flex; justify-content: flex-end; margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.logo-input { position: absolute; width: 1px !important; height: 1px !important; overflow: hidden; clip: rect(0, 0, 0, 0); clip-path: inset(50%); white-space: nowrap; }
.logo-dropzone { display: flex; align-items: center; gap: 16px; width: 100%; padding: 18px; border: 1px dashed var(--tenant-border, #b8cdbd); border-radius: 12px; background: var(--tenant-surface-subtle, #f7f9f7); text-align: left; transition: border-color .2s, background-color .2s; }
.logo-dropzone:hover:not(:disabled), .logo-dropzone-over { border-color: var(--tenant-ink, #285d43); background: var(--tenant-surface, #edf5ef); }
.logo-dropzone-error { border-color: #a13838; }
.logo-dropzone:focus-visible { outline: 3px solid var(--tenant-ink, #285d43); outline-offset: 3px; }
.logo-dropzone:disabled { opacity: .6; cursor: wait; }
.logo-thumbnail, .logo-upload-icon { display: grid; flex: 0 0 64px; place-items: center; width: 64px; height: 64px; overflow: hidden; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 10px; background: #fff; color: var(--tenant-ink, #285d43); }
.logo-thumbnail img { width: 100%; height: 100%; object-fit: contain; }
.logo-upload-icon svg { width: 25px; height: 25px; }
.logo-dropzone-copy { display: grid; min-width: 0; gap: 5px; }
.logo-dropzone-copy strong { color: var(--tenant-ink, #285d43); font-size: 13px; }
.logo-dropzone-copy span { color: var(--tenant-muted, #718379); font-size: 12px; overflow-wrap: anywhere; }
.logo-dropzone-copy small { color: var(--tenant-muted, #718379); font-size: 11px; }
.logo-error { margin-top: 10px !important; }
.logo-error .text-button { margin: 0 0 0 4px; }
.business-hours-day .text-button { margin-top: 0; }
.settings-panel .business-hours-toggle { display: flex; align-items: center; gap: 9px; margin: 18px 0; padding: 14px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 9px; background: var(--tenant-surface-subtle, #f7f9f7); font-size: 13px; }
.business-hours-toggle input { width: 17px; height: 17px; }
.business-hours-days { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 20px; }
.business-hours-day { min-width: 0; padding: 14px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 9px; }
.business-hours-day > header { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.business-hours-day h4 { margin: 0; font-size: 13px; }
.availability-empty { padding: 8px 0; color: var(--tenant-muted, #718379); font-size: 12px; }
.business-hour-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; align-items: end; gap: 8px; margin-top: 9px; }
.business-hour-row label { display: grid; gap: 5px; margin: 0; color: var(--tenant-muted, #718379); font-size: 11px; }
.business-hour-row input { min-width: 0; height: 38px; padding: 0 8px; font-size: 12px; }
.business-hour-row .secondary-button { min-height: 38px; padding: 0 10px; font-size: 11px; }
.holiday-list { display: grid; gap: 10px; margin-top: 18px; }
.holiday-row { display: grid; grid-template-columns: minmax(120px, .8fr) minmax(150px, 1.2fr) minmax(170px, 1fr) auto; align-items: end; gap: 10px; }
.holiday-row label { display: grid; gap: 5px; margin: 0; color: var(--tenant-muted, #718379); font-size: 11px; }
.holiday-row input, .holiday-row select { min-width: 0; min-height: 38px; padding: 0 8px; font-size: 12px; }
.holiday-row .secondary-button { min-height: 38px; padding: 0 10px; font-size: 11px; }
.holiday-add { margin: 14px 0; }
@media (max-width: 760px) {
  .settings-tabs { padding-left: 12px; padding-right: 12px; }
  .settings-panel { padding: 22px 18px; }
  .settings-alerts { padding-left: 18px; padding-right: 18px; }
  .settings-actions button { width: 100%; }
  .business-hours-days { grid-template-columns: 1fr; }
  .business-hour-row { grid-template-columns: 1fr 1fr; }
  .business-hour-row .secondary-button { grid-column: 1 / -1; justify-self: end; }
  .holiday-row { grid-template-columns: 1fr 1fr; }
  .holiday-row label:nth-child(2) { grid-column: 1 / -1; }
  .holiday-row .secondary-button { justify-self: end; }
}
</style>
