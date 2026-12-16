export interface User {
  id: number
  name: string
  email: string
  role: 'master' | 'therapist'
  must_change_password: boolean
}

export async function request(path: string, options: RequestInit = {}) {
  return fetch(path, {
    credentials: 'same-origin',
    ...options,
    headers: { Accept: 'application/json', ...options.headers },
  })
}

export async function getCsrfToken(): Promise<string> {
  const response = await request('/api/csrf-token')
  if (!response.ok) throw new Error('Não foi possível iniciar a sessão. Tente novamente.')
  const data: { token: string } = await response.json()
  return data.token
}
