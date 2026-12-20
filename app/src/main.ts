import { createApp } from 'vue'
import './style.css'
import { router } from './router'
import AdminApp from './AdminApp.vue'
import TenantApp from './TenantApp.vue'

const isAdmin = window.location.hostname.toLowerCase().startsWith('admin.')
const isInvitation = window.location.pathname === '/primeiro-acesso'
const app = isAdmin ? createApp(AdminApp) : createApp(TenantApp, { invitation: isInvitation })

if (isAdmin) document.title = 'Administração da plataforma'
else if (!isInvitation) app.use(router)

app.mount('#app')
