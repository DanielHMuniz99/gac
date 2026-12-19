import { createApp } from 'vue'
import './style.css'
import App from './App.vue'
import { router } from './router'
import AdminApp from './AdminApp.vue'
import TenantInvitationView from './components/TenantInvitationView.vue'

const app = window.location.hostname.toLowerCase().startsWith('admin.')
  ? createApp(AdminApp)
  : window.location.pathname === '/primeiro-acesso'
    ? createApp(TenantInvitationView)
    : createApp(App).use(router)

app.mount('#app')
