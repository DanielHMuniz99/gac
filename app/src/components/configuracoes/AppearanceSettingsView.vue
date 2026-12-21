<script setup lang="ts">
import { inject, onBeforeUnmount, onMounted, ref } from 'vue'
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

function chooseLogo(event: Event) {
  const input = event.target as HTMLInputElement
  if (preview.value) URL.revokeObjectURL(preview.value)
  logo.value = input.files?.[0] ?? null
  preview.value = logo.value ? URL.createObjectURL(logo.value) : ''
  if (logo.value) removeLogo.value = false
}

function clearLogo() {
  if (preview.value) URL.revokeObjectURL(preview.value)
  preview.value = ''
  logo.value = null
  if (fileInput.value) fileInput.value.value = ''
  removeLogo.value = true
}

onBeforeUnmount(() => {
  if (preview.value) URL.revokeObjectURL(preview.value)
})

async function save() {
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
    <h2>Configurações</h2>
    <p class="subtitle">Personalize a identidade visual e configure o expediente da clínica.</p>
    <form class="content-card form-card appearance-form" @submit.prevent="save">
      <h3>Aparência e acesso</h3>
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

      <label for="logo">Logo da empresa</label>
      <div v-if="preview || (!removeLogo && appearance?.logo_url)" class="appearance-preview">
        <img :src="preview || appearance?.logo_url || ''" alt="Prévia da logo" />
      </div>
      <input id="logo" ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" @change="chooseLogo" />
      <p class="appearance-help">PNG, JPG ou WebP, até 1 MB.</p>
      <button v-if="preview || (!removeLogo && appearance?.logo_url)" type="button" class="secondary-button" @click="clearLogo">Remover logo</button>
      <p v-if="removeLogo" class="appearance-help">A logo será removida ao salvar.</p>

      <p v-if="error" class="error" role="alert">{{ error }}</p>
      <p v-if="success" class="notice notice-success" role="status">{{ success }}</p>
      <div><button type="submit" class="action-button" :disabled="busy">{{ busy ? 'Salvando...' : 'Salvar configurações' }}</button></div>
    </form>
    <section class="content-card form-card business-hours-card" aria-labelledby="business-hours-title">
      <h3 id="business-hours-title">Expediente da clínica</h3>
      <p class="appearance-help">Cadastre uma ou mais faixas por dia. O expediente só limita a agenda dos profissionais quando a opção abaixo estiver ativada.</p>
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
      <button type="button" class="action-button" :disabled="scheduleBusy" @click="saveBusinessHours">{{ scheduleBusy ? 'Salvando...' : 'Salvar expediente' }}</button>
    </section>
    <section class="content-card form-card business-hours-card" aria-labelledby="calendar-holidays-title">
      <h3 id="calendar-holidays-title">Feriados e datas especiais</h3>
      <p class="appearance-help">O calendário considera as datas padrão e móveis da agenda. Você pode permitir atendimento ou definir datas próprias e seu comportamento.</p>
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
      <button type="button" class="action-button" :disabled="calendarBusy" @click="saveCalendarHolidays">{{ calendarBusy ? 'Salvando...' : 'Salvar calendário' }}</button>
    </section>
  </section>
</template>

<style scoped>
.business-hours-card { max-width: 900px; margin-top: 20px; }
.business-hours-toggle { display: flex; align-items: center; gap: 9px; margin: 18px 0; font-size: 13px; }
.business-hours-toggle input { width: 17px; height: 17px; }
.business-hours-days { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 20px; }
.business-hours-day { min-width: 0; padding: 14px; border: 1px solid var(--tenant-border, #e5ece6); border-radius: 9px; }
.business-hours-day > header { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
.business-hours-day h4 { margin: 0; font-size: 13px; }
.availability-empty { padding: 8px 0; color: var(--tenant-muted, #718379); font-size: 12px; }
.business-hour-row { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) auto; align-items: end; gap: 8px; margin-top: 9px; }
.business-hour-row label { display: grid; gap: 5px; color: var(--tenant-muted, #718379); font-size: 11px; }
.business-hour-row input { min-width: 0; height: 38px; padding: 0 8px; font-size: 12px; }
.business-hour-row .secondary-button { min-height: 38px; padding: 0 10px; font-size: 11px; }
.holiday-list { display: grid; gap: 10px; margin-top: 18px; }
.holiday-row { display: grid; grid-template-columns: minmax(120px, .8fr) minmax(150px, 1.2fr) minmax(170px, 1fr) auto; align-items: end; gap: 10px; }
.holiday-row label { display: grid; gap: 5px; margin: 0; color: var(--tenant-muted, #718379); font-size: 11px; }
.holiday-row input, .holiday-row select { min-width: 0; min-height: 38px; padding: 0 8px; font-size: 12px; }
.holiday-row .secondary-button { min-height: 38px; padding: 0 10px; font-size: 11px; }
.holiday-add { margin: 14px 0; }
@media (max-width: 760px) {
  .business-hours-days { grid-template-columns: 1fr; }
  .business-hour-row { grid-template-columns: 1fr 1fr; }
  .business-hour-row .secondary-button { grid-column: 1 / -1; justify-self: end; }
  .holiday-row { grid-template-columns: 1fr 1fr; }
  .holiday-row label:nth-child(2) { grid-column: 1 / -1; }
  .holiday-row .secondary-button { justify-self: end; }
}
</style>
