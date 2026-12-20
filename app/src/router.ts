import { createRouter, createWebHistory } from 'vue-router'
import ConsultoryView from './components/ConsultoryView.vue'
import CareCycleView from './components/CareCycleView.vue'
import StartAttendanceView from './components/StartAttendanceView.vue'
import HomeView from './components/HomeView.vue'
import AnamnesisTemplatesView from './components/AnamnesisTemplatesView.vue'
import AnamnesisTemplateBuilderView from './components/AnamnesisTemplateBuilderView.vue'
import AnamnesisTemplatePreviewView from './components/AnamnesisTemplatePreviewView.vue'
import PatientsView from './components/PatientsView.vue'
import FormTemplate from './templates/FormTemplate.vue'
import ListTemplate from './templates/ListTemplate.vue'
import TherapistDetailView from './components/TherapistDetailView.vue'
import TherapistsView from './components/TherapistsView.vue'
import AppearanceSettingsView from './components/AppearanceSettingsView.vue'
import AppointmentsView from './components/agendamentos/AppointmentsView.vue'
import NewAppointmentView from './components/agendamentos/NewAppointmentView.vue'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', name: 'home', component: HomeView },
    { path: '/consultorio', name: 'consultory', component: ConsultoryView },
    { path: '/agendamentos', name: 'appointments', component: AppointmentsView },
    { path: '/agendamentos/novo', name: 'appointment-new', component: NewAppointmentView },
    { path: '/consultorio/iniciar', name: 'start-attendance', component: StartAttendanceView },
    { path: '/ciclos/:uid([0-9a-f]{32})', name: 'cycle', component: CareCycleView },
    { path: '/terapeutas', name: 'therapists', component: TherapistsView, meta: { master: true } },
    { path: '/terapeutas/:uid([0-9a-f]{32})', name: 'therapist', component: TherapistDetailView, meta: { master: true } },
    { path: '/pacientes', name: 'patients', component: PatientsView, meta: { master: true } },
    { path: '/configuracoes', name: 'settings', component: AppearanceSettingsView, meta: { master: true } },
    { path: '/modelos-anamnese', name: 'anamnesis-templates', component: AnamnesisTemplatesView },
    { path: '/modelos-anamnese/novo', name: 'anamnesis-template-new', component: AnamnesisTemplateBuilderView },
    { path: '/modelos-anamnese/:uid([0-9a-f]{32})', name: 'anamnesis-template', component: AnamnesisTemplatePreviewView },
    { path: '/modelos/lista', name: 'template-list', component: ListTemplate, meta: { master: true } },
    { path: '/modelos/formulario', name: 'template-form', component: FormTemplate, meta: { master: true } },
    { path: '/:pathMatch(.*)*', redirect: '/' },
  ],
})
