import { usePage } from '@inertiajs/vue3'

export function useCsrfToken(): string {
  const page = usePage()
  const token = page.props.csrfToken
  return typeof token === 'string' ? token : ''
}

export function csrfHeaders(extra: Record<string, string> = {}): Record<string, string> {
  const token = useCsrfToken()
  return token ? { 'X-CSRF-Token': token, ...extra } : { ...extra }
}
