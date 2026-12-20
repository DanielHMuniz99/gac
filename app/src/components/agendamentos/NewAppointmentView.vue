<script setup lang="ts">
import { computed, ref } from 'vue'
import MonthCalendar from '../MonthCalendar.vue'

defineEmits<{ 'session-expired': [] }>()

const modes = [
  { id: 'programming', title: 'Programar atendimentos', description: 'Monte uma rotina com atendimentos únicos ou recorrentes.' },
  { id: 'service', title: 'Agendar serviço', description: 'Atendimento com paciente, profissional, convênio e serviço.' },
  { id: 'event', title: 'Agendar evento', description: 'Reuniões, plantões, bloqueios ou atividades coletivas.' },
] as const
type Mode = typeof modes[number]['id']

const mode = ref<Mode>('programming')
const programmingSteps = ['Dados da programação', 'Atendimentos', 'Sugestão inteligente', 'Validar e confirmar']
const programmingStep = ref(0)
const programmingPayment = ref('Particular')
const eventName = ref('')
const visibility = ref('publico')
const eventDate = ref('')
const eventTime = ref('')
const selectedDate = ref(new Date())
const showNewService = ref(false)
const serviceName = ref('')
const serviceDuration = ref('')
const servicePrice = ref('')
const saveService = ref(false)
const comments = ref([{ id: 0, text: '' }])
let nextCommentId = 1

const selectedMode = computed(() => modes.find((item) => item.id === mode.value)!.title)
const summaryDate = computed(() => {
  if (mode.value === 'event') {
    if (!eventDate.value && !eventTime.value) return 'Aguardando escolha'
    const date = eventDate.value ? eventDate.value.split('-').reverse().join('/') : 'Sem data'
    return eventTime.value ? `${date} às ${eventTime.value}` : date
  }
  return `${selectedDate.value.toLocaleDateString('pt-BR')} · horário não selecionado`
})

function cancelNewService() {
  showNewService.value = false
  serviceName.value = ''
  serviceDuration.value = ''
  servicePrice.value = ''
  saveService.value = false
}
</script>

<template>
  <div class="appointment-hero">
    <div>
      <span class="hero-label">NOVO COMPROMISSO</span>
      <h2 class="appointment-hero-title">Novo agendamento</h2>
      <p>Organize atendimentos e eventos em um fluxo guiado.</p>
      <div class="hero-tags">
        <span>Cadastro guiado</span>
        <span>Paciente e convênio</span>
        <span>Serviço e horários</span>
      </div>
    </div>
    <div class="hero-actions">
      <button type="button" class="hero-outline" disabled>Calendário operacional</button>
      <RouterLink to="/agendamentos" class="secondary-button">← Voltar para agenda</RouterLink>
    </div>
  </div>

  <div class="appointment-layout">
    <div>
      <section class="content-card form-card" aria-labelledby="appointment-mode-title">
        <h3 id="appointment-mode-title">Tipo de agendamento</h3>
        <p>Escolha o tipo para visualizar os campos correspondentes.</p>
        <div class="mode-grid">
          <button
            v-for="item in modes"
            :key="item.id"
            type="button"
            class="option-card mode-option"
            :class="{ 'mode-option-active': mode === item.id }"
            :aria-pressed="mode === item.id"
            @click="mode = item.id"
          >
            <strong>{{ item.title }}</strong>
            <small>{{ item.description }}</small>
          </button>
        </div>
      </section>

      <template v-if="mode === 'programming'">
        <nav class="content-card programming-steps" aria-label="Etapas da programação">
          <button
            v-for="(step, index) in programmingSteps"
            :key="step"
            type="button"
            class="programming-step"
            :class="{ 'programming-step-active': programmingStep === index }"
            :aria-current="programmingStep === index ? 'step' : undefined"
            @click="programmingStep = index"
          ><span>{{ index + 1 }}</span>{{ step }}</button>
        </nav>

        <section class="content-card form-card programming-card" aria-labelledby="programming-title">
          <div class="programming-actions">
            <button type="button" class="secondary-button" disabled>Verificar disponibilidade</button>
            <label class="checkbox-label programming-checkbox"><input type="checkbox" disabled /> Criar sessões disponíveis e deixar conflitos pendentes</label>
            <button type="button" class="action-button" disabled>Confirmar programação</button>
          </div>
          <p class="condition-note">Prévia da interface: disponibilidade, validação e salvamento ainda não estão disponíveis.</p>

          <div class="programming-content">
            <h3 id="programming-title">{{ programmingSteps[programmingStep] }}</h3>
            <template v-if="programmingStep === 0">
              <p>Informe os dados iniciais para organizar os atendimentos.</p>
              <div class="field-grid">
                <div>
                  <label for="programming-patient">Paciente</label>
                  <select id="programming-patient" disabled><option>Seleção disponível após integração</option></select>
                </div>
                <div>
                  <label for="programming-payment">Forma de atendimento</label>
                  <select id="programming-payment" v-model="programmingPayment">
                    <option>Particular</option>
                    <option>Convênio</option>
                  </select>
                </div>
              </div>
            </template>
            <template v-else-if="programmingStep === 1">
              <p>Organize os atendimentos que farão parte da programação.</p>
              <div class="programming-item">
                <strong>Atendimento 1</strong>
                <p>A definição de serviço, profissional e recorrência estará disponível após a integração.</p>
              </div>
            </template>
            <template v-else-if="programmingStep === 2">
              <p>As sugestões de datas e horários estarão disponíveis após a integração.</p>
            </template>
            <template v-else>
              <p>A validação e a confirmação da programação estarão disponíveis após a integração.</p>
            </template>
            <p class="field-help">Os campos detalhados e as regras da programação ainda serão definidos.</p>
            <div class="programming-navigation">
              <button type="button" class="secondary-button" :disabled="programmingStep === 0" @click="programmingStep--">Anterior</button>
              <button type="button" class="secondary-button" :disabled="programmingStep === programmingSteps.length - 1" @click="programmingStep++">Próxima etapa</button>
            </div>
          </div>
        </section>
      </template>

      <section v-else class="content-card form-card appointment-form" aria-labelledby="appointment-data-title">
        <h3 id="appointment-data-title">Dados do agendamento</h3>
        <p>Preencha as informações para visualizar o resumo. Nada será salvo.</p>
        <form @submit.prevent>
          <template v-if="mode === 'event'">
            <label for="event-name">Nome para o evento</label>
            <input id="event-name" v-model="eventName" type="text" placeholder="Ex.: reunião clínica ou treinamento" />

            <fieldset class="visibility-field">
              <legend>Visibilidade do evento</legend>
              <div class="visibility-options">
                <label class="visibility-option">
                  <input v-model="visibility" type="radio" value="publico" name="visibility" />
                  <span><strong>Público</strong><small>Visível na agenda geral da empresa.</small></span>
                </label>
                <label class="visibility-option">
                  <input v-model="visibility" type="radio" value="privado" name="visibility" />
                  <span><strong>Privado</strong><small>Visível para você e os profissionais selecionados.</small></span>
                </label>
              </div>
              <p class="field-help">A privacidade será aplicada quando o cadastro for implementado.</p>
            </fieldset>
          </template>

          <template v-else>
            <div class="field-heading">
              <label for="appointment-patient">Paciente existente</label>
              <button type="button" class="secondary-button" disabled>+ Novo paciente</button>
            </div>
            <select id="appointment-patient" disabled>
              <option>Seleção disponível após integração</option>
            </select>
          </template>

          <div class="field-grid">
            <div>
              <label for="appointment-professional">{{ mode === 'event' ? 'Profissionais' : 'Profissional' }}</label>
              <select id="appointment-professional" disabled>
                <option>Seleção disponível após integração</option>
              </select>
            </div>
            <div v-if="mode === 'service'">
              <label for="appointment-insurance">Convênio</label>
              <select id="appointment-insurance" disabled>
                <option>Particular / Sem convênio</option>
              </select>
            </div>
          </div>
          <p v-if="mode === 'event'" class="field-help">A seleção de profissionais estará disponível após a integração.</p>

          <template v-if="mode === 'service'">
            <label for="appointment-procedure">Procedimento do convênio</label>
            <select id="appointment-procedure" disabled>
              <option>Seleção disponível após integração</option>
            </select>
            <p class="field-help">Os procedimentos dependerão do convênio e do profissional selecionados.</p>
            <button type="button" class="secondary-button inline-action" disabled>+ Cadastrar guia</button>

            <div class="field-heading">
              <label for="appointment-service">Serviço</label>
              <button type="button" class="secondary-button" :aria-expanded="showNewService" @click="showNewService = !showNewService">
                {{ showNewService ? 'Fechar' : '+ Novo serviço' }}
              </button>
            </div>
            <select id="appointment-service" disabled>
              <option>Seleção disponível após integração</option>
            </select>

            <div v-if="showNewService" class="new-service">
              <h3>Novo serviço</h3>
              <label for="service-name">Nome do serviço</label>
              <input id="service-name" v-model="serviceName" type="text" />
              <div class="field-grid">
                <div>
                  <label for="service-duration">Duração (minutos)</label>
                  <input id="service-duration" v-model="serviceDuration" type="number" min="1" />
                </div>
                <div>
                  <label for="service-price">Preço <span class="optional">(opcional)</span></label>
                  <input id="service-price" v-model="servicePrice" type="text" inputmode="decimal" placeholder="0,00" />
                </div>
              </div>
              <label class="checkbox-label"><input v-model="saveService" type="checkbox" /> Salvar serviço para uso futuro</label>
              <p class="field-help">Nesta prévia, o serviço não será cadastrado.</p>
              <button type="button" class="secondary-button inline-action" @click="cancelNewService">Cancelar novo serviço</button>
            </div>

            <div class="calendar-section">
              <div class="calendar-title">
                <div>
                  <h3>Calendário inteligente</h3>
                  <p>Selecione uma data para a prévia. A disponibilidade ainda não é verificada.</p>
                </div>
                <span class="status-badge">Não integrado</span>
              </div>
              <MonthCalendar v-model="selectedDate" />
              <p class="condition-note">Os horários disponíveis serão exibidos após a integração.</p>
            </div>
          </template>

          <div v-else class="field-grid">
            <div>
              <label for="event-date">Data</label>
              <input id="event-date" v-model="eventDate" type="date" />
            </div>
            <div>
              <label for="event-time">Hora</label>
              <input id="event-time" v-model="eventTime" type="time" />
            </div>
          </div>

          <div class="comments">
            <label for="appointment-comment-0">Observações / Comentários</label>
            <div v-for="(comment, index) in comments" :key="comment.id" class="comment-row">
              <label v-if="index > 0" :for="`appointment-comment-${comment.id}`" class="sr-only">Comentário {{ index + 1 }}</label>
              <textarea :id="`appointment-comment-${comment.id}`" v-model="comment.text" placeholder="Escreva uma observação..."></textarea>
              <button v-if="index > 0" type="button" class="secondary-button" :aria-label="`Remover comentário ${index + 1}`" @click="comments.splice(index, 1)">Remover</button>
            </div>
            <button type="button" class="secondary-button inline-action" @click="comments.push({ id: nextCommentId++, text: '' })">+ Adicionar comentário</button>
          </div>

          <div class="form-actions">
            <RouterLink to="/agendamentos" class="secondary-button">Voltar</RouterLink>
            <button type="submit" class="action-button" disabled>Salvar agendamento</button>
          </div>
        </form>
      </section>
    </div>

    <aside class="appointment-sidebar">
      <section class="content-card form-card" aria-labelledby="summary-title">
        <h3 id="summary-title">{{ mode === 'programming' ? 'Resumo da programação' : 'Resumo rápido' }}</h3>
        <p>As informações são apenas uma prévia.</p>
        <dl class="summary-list">
          <template v-if="mode === 'programming'">
            <div><dt>Paciente</dt><dd>Não selecionado</dd></div>
            <div><dt>Forma</dt><dd>{{ programmingPayment }}</dd></div>
            <div><dt>Atendimentos</dt><dd>1 em edição</dd></div>
            <div><dt>Sessões previstas</dt><dd>Aguardando prévia</dd></div>
            <div><dt>Precisam de atenção</dt><dd>Não verificado</dd></div>
            <div><dt>Validação</dt><dd>Não verificada</dd></div>
          </template>
          <template v-else>
            <div><dt>Modo atual</dt><dd>{{ selectedMode }}</dd></div>
            <div><dt>Paciente</dt><dd>{{ mode === 'event' ? 'Não se aplica' : 'Não selecionado' }}</dd></div>
            <div><dt>Profissional</dt><dd>Ainda não definido</dd></div>
            <div><dt>{{ mode === 'event' ? 'Evento' : 'Serviço' }}</dt><dd>{{ mode === 'event' ? eventName || 'Aguardando nome' : (showNewService && serviceName) || 'Aguardando seleção' }}</dd></div>
            <div><dt>Data e hora</dt><dd>{{ summaryDate }}</dd></div>
          </template>
        </dl>
      </section>
      <section v-if="mode !== 'programming'" class="content-card form-card" aria-labelledby="guidance-title">
        <h3 id="guidance-title">Boas práticas</h3>
        <p>Confira os dados antes de registrar um atendimento ou evento.</p>
        <p class="condition-note">Use um paciente já cadastrado para manter o histórico organizado.</p>
        <p class="condition-note">Para reuniões e atividades sem atendimento individual, utilize o modo de evento.</p>
      </section>
    </aside>
  </div>
</template>

<style scoped>
.appointment-hero { display: flex; justify-content: space-between; align-items: center; gap: 24px; padding: 28px; border-radius: 16px; background: var(--tenant-primary, #285d43); color: var(--tenant-on-primary, #fff); }
.hero-label { font-size: 10px; font-weight: 750; letter-spacing: 1.5px; }
.appointment-hero h2 { margin: 12px 0 8px; color: var(--tenant-on-primary, #fff); }
:global(:root[data-tenant-theme] .appointment-hero .appointment-hero-title) { color: var(--tenant-on-primary); }
.appointment-hero p { max-width: 580px; margin: 0; font-size: 13px; line-height: 1.6; }
.hero-tags { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
.hero-tags span { padding: 7px 10px; border: 1px solid color-mix(in srgb, currentColor 28%, transparent); border-radius: 20px; font-size: 11px; font-weight: 650; }
.hero-actions { display: grid; flex-shrink: 0; gap: 8px; }
.hero-outline { min-height: 43px; padding: 0 19px; border: 1px solid currentColor; border-radius: 8px; background: transparent; color: inherit; font-size: 13px; font-weight: 650; opacity: .7; cursor: not-allowed; }
.mode-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 20px; }
.mode-option-active { outline: 2px solid var(--tenant-ink, #285d43); outline-offset: -2px; }
.appointment-layout { display: grid; grid-template-columns: minmax(0, 2fr) minmax(220px, 1fr); gap: 20px; align-items: start; }
.programming-steps { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 4px; padding: 8px; }
.programming-step { display: flex; align-items: center; gap: 8px; min-width: 0; padding: 10px; border: 0; border-radius: 8px; background: transparent; color: var(--tenant-muted, #597061); text-align: left; font-size: 11px; font-weight: 650; }
.programming-step span { display: grid; flex-shrink: 0; place-items: center; width: 26px; height: 26px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; background: #fff; color: var(--tenant-ink, #285d43); }
.programming-step-active { background: var(--tenant-surface, #edf5ef); color: var(--tenant-ink, #285d43); }
.programming-actions, .programming-navigation { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; }
.programming-actions .action-button { margin-left: auto; }
.programming-actions button:disabled, .programming-navigation button:disabled { cursor: not-allowed; }
.programming-checkbox { margin: 0 !important; color: var(--tenant-muted, #718379) !important; font-size: 11px !important; font-weight: 400 !important; }
.programming-content { margin-top: 24px; padding-top: 22px; border-top: 1px solid var(--tenant-border, #e5ece6); }
.programming-content select:disabled { background: var(--tenant-surface-subtle, #f7f9f7); color: var(--tenant-muted, #718379); opacity: 1; }
.programming-item { margin-top: 18px; padding: 16px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 10px; background: var(--tenant-surface-subtle, #f7f9f7); font-size: 13px; }
.programming-item p { margin-top: 6px; }
.programming-navigation { justify-content: flex-end; margin-top: 20px; }
.appointment-form form { max-width: none; }
.field-heading { display: flex; align-items: end; justify-content: space-between; gap: 12px; margin: 20px 0 8px; }
.field-heading label { margin: 0; }
.field-heading button { min-height: 36px; }
.appointment-form :is(select, input):disabled { background: var(--tenant-surface-subtle, #f7f9f7); color: var(--tenant-muted, #718379); opacity: 1; }
.appointment-form button:disabled { cursor: not-allowed; }
.field-help { margin-top: 8px !important; font-size: 12px !important; }
.inline-action { margin-top: 12px; }
.visibility-field { border: 0; margin: 20px 0 0; padding: 0; min-width: 0; }
.visibility-field legend { color: var(--tenant-ink, #385044); font-size: 13px; font-weight: 650; }
.visibility-options { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-top: 8px; }
.visibility-option { display: flex !important; align-items: flex-start; gap: 10px; padding: 14px; margin: 0 !important; border: 1px solid var(--tenant-border, #dce5de); border-radius: 8px; }
.visibility-option input, .checkbox-label input { width: auto; height: auto; margin: 3px 0 0; }
.visibility-option small { display: block; margin-top: 5px; font-weight: 400; line-height: 1.5; }
.new-service { margin-top: 16px; padding: 18px; border: 1px solid var(--tenant-border, #dce5de); border-radius: 10px; }
.checkbox-label { display: flex !important; align-items: flex-start; gap: 8px; }
.calendar-section { margin-top: 28px; }
.calendar-title { display: flex; align-items: start; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
.calendar-title .status-badge { white-space: nowrap; }
.comments { margin-top: 24px; }
.comment-row { display: flex; align-items: start; gap: 8px; margin-top: 8px; }
.comment-row textarea { flex: 1; min-width: 0; }
.summary-list { display: grid; gap: 8px; margin: 20px 0 0; }
.summary-list > div { padding: 12px; border: 1px solid var(--tenant-border, #e0e9e2); border-radius: 9px; background: var(--tenant-surface-subtle, #f7f9f7); }
.summary-list dt { color: var(--tenant-muted, #718379); font-size: 10px; font-weight: 700; letter-spacing: .8px; text-transform: uppercase; margin-bottom: 6px; }
.summary-list dd { margin: 0; font-size: 13px; font-weight: 650; overflow-wrap: anywhere; }
@media (max-width: 800px) {
  .appointment-layout { grid-template-columns: 1fr; }
  .programming-steps { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
@media (max-width: 480px) {
  .appointment-hero { align-items: flex-start; flex-direction: column; padding: 22px; }
  .hero-actions { width: 100%; }
  .mode-grid { grid-template-columns: 1fr; }
  .visibility-options { grid-template-columns: 1fr; }
  .field-heading, .calendar-title { align-items: flex-start; flex-direction: column; }
  .programming-actions .action-button { margin-left: 0; }
}
</style>
