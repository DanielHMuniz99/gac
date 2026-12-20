import type { InjectionKey, Ref } from 'vue'

export interface TenantAppearance {
  browser_title: string | null
  primary_color: string | null
  login_message: string | null
  logo_url: string | null
}

export const appearanceKey: InjectionKey<Ref<TenantAppearance>> = Symbol('tenant appearance')
