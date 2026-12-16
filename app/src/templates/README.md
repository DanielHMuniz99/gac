# Modelos de tela

Layouts de referência para copiar ao criar novas telas. Não entram no menu; só abrem por URL (somente master):

- `/modelos/lista` → `ListTemplate.vue`
- `/modelos/formulario` → `FormTemplate.vue`

Para uma tela real: copie o modelo para `components/`, ajuste e registre a rota em `src/router.ts`.
Para lista + cadastro ligados à API, use `components/ResourceView.vue` com uma config (veja `TherapistsView.vue`).
