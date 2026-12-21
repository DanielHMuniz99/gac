import { createRouter, createWebHistory } from 'vue-router'
import ConsultoryView from './components/consultorio/ConsultoryView.vue'
import CareCycleView from './components/ciclos/CareCycleView.vue'
import StartAttendanceView from './components/atendimentos/StartAttendanceView.vue'
import HomeView from './components/inicio/HomeView.vue'
import AnamnesisTemplatesView from './components/modelos-anamnese/AnamnesisTemplatesView.vue'
import AnamnesisTemplateBuilderView from './components/modelos-anamnese/AnamnesisTemplateBuilderView.vue'
import AnamnesisTemplatePreviewView from './components/modelos-anamnese/AnamnesisTemplatePreviewView.vue'
import PatientsView from './components/pacientes/PatientsView.vue'
import PatientDetailView from './components/pacientes/PatientDetailView.vue'
import InsurancesView from './components/convenios/InsurancesView.vue'
import ServicesView from './components/servicos/ServicesView.vue'
import FormTemplate from './templates/FormTemplate.vue'
import ListTemplate from './templates/ListTemplate.vue'
import TherapistDetailView from './components/terapeutas/TherapistDetailView.vue'
import TherapistsView from './components/terapeutas/TherapistsView.vue'
import AppearanceSettingsView from './components/configuracoes/AppearanceSettingsView.vue'
import AppointmentsView from './components/agendamentos/AppointmentsView.vue'
import NewAppointmentView from './components/agendamentos/NewAppointmentView.vue'
import AppointmentSeriesView from './components/agendamentos/AppointmentSeriesView.vue'
import RoomsSettingsView from './components/configuracoes/RoomsSettingsView.vue'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'home', component: HomeView },
    { path: '/consultorio', name: 'consultory', component: ConsultoryView, meta: { breadcrumb: 'Consultório' } },
    { path: '/agendamentos', name: 'appointments', component: AppointmentsView },
    { path: '/agendamentos/novo', name: 'appointment-new', component: NewAppointmentView, meta: { breadcrumb: 'Novo agendamento' } },
    { path: '/agendamentos/series/nova', name: 'appointment-series-new', component: AppointmentSeriesView, meta: { master: true, breadcrumb: 'Nova série de atendimentos' } },
    { path: '/consultorio/iniciar', name: 'start-attendance', component: StartAttendanceView, meta: { breadcrumb: 'Iniciar atendimento' } },
    { path: '/ciclos/:uid([0-9a-f]{32})', name: 'cycle', component: CareCycleView, meta: { breadcrumb: 'Ciclo do paciente' } },
    { path: '/terapeutas', name: 'therapists', component: TherapistsView, meta: { master: true } },
    { path: '/terapeutas/novo', name: 'therapist-new', component: TherapistsView, meta: { master: true, breadcrumb: 'Novo terapeuta' } },
    { path: '/terapeutas/:uid([0-9a-f]{32})', name: 'therapist', component: TherapistDetailView, meta: { master: true, breadcrumb: 'Detalhes do terapeuta' } },
    { path: '/pacientes', name: 'patients', component: PatientsView, meta: { master: true } },
    { path: '/pacientes/novo', name: 'patient-new', component: PatientsView, meta: { master: true, breadcrumb: 'Novo paciente' } },
    { path: '/pacientes/:uid([0-9a-f]{32})', name: 'patient', component: PatientDetailView, meta: { master: true, breadcrumb: 'Detalhes do paciente' } },
    { path: '/convenios', name: 'insurances', component: InsurancesView, meta: { master: true, breadcrumb: 'Convênios' } },
    { path: '/convenios/novo', name: 'insurance-new', component: InsurancesView, meta: { master: true, breadcrumb: 'Novo convênio' } },
    { path: '/servicos', name: 'services', component: ServicesView, meta: { master: true, breadcrumb: 'Serviços' } },
    { path: '/servicos/novo', name: 'service-new', component: ServicesView, meta: { master: true, breadcrumb: 'Novo serviço' } },
    { path: '/configuracoes', name: 'settings', component: AppearanceSettingsView, meta: { master: true, breadcrumb: 'Configurações' } },
    { path: '/salas', name: 'rooms', component: RoomsSettingsView, meta: { master: true, breadcrumb: 'Salas' } },
    { path: '/modelos-anamnese', name: 'anamnesis-templates', component: AnamnesisTemplatesView, meta: { breadcrumb: 'Modelos de anamnese' } },
    { path: '/modelos-anamnese/novo', name: 'anamnesis-template-new', component: AnamnesisTemplateBuilderView, meta: { breadcrumb: 'Novo modelo' } },
    { path: '/modelos-anamnese/:uid([0-9a-f]{32})', name: 'anamnesis-template', component: AnamnesisTemplatePreviewView, meta: { breadcrumb: 'Pré-visualização' } },
    { path: '/modelos/lista', name: 'template-list', component: ListTemplate, meta: { master: true } },
    { path: '/modelos/formulario', name: 'template-form', component: FormTemplate, meta: { master: true } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})
