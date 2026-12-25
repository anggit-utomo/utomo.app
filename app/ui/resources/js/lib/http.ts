export interface ApiErrorResult {
  status: number
  message: string
  kind: 'auth' | 'forbidden' | 'not_found' | 'conflict' | 'csrf' | 'validation' | 'rate_limit' | 'admission' | 'unknown'
}

export async function parseApiError(res: Response, fallback = 'Request failed.'): Promise<ApiErrorResult> {
  let serverMessage: string | null = null
  try {
    const body = (await res.json()) as { error?: string; message?: string }
    serverMessage = body.error ?? body.message ?? null
  } catch {
    serverMessage = null
  }

  switch (res.status) {
    case 401:
      return { status: 401, kind: 'auth', message: serverMessage ?? 'Your session has expired. Please sign in again.' }
    case 403:
      return { status: 403, kind: 'forbidden', message: serverMessage ?? 'You do not have permission to perform this action.' }
    case 404:
      return { status: 404, kind: 'not_found', message: serverMessage ?? 'The requested resource was not found.' }
    case 409:
      return { status: 409, kind: 'conflict', message: serverMessage ?? 'Conflict detected (stale generation or concurrent change). Refresh and try again.' }
    case 419:
      return { status: 419, kind: 'csrf', message: serverMessage ?? 'Your session token expired. Refresh the page and try again.' }
    case 422:
      return { status: 422, kind: 'validation', message: serverMessage ?? fallback }
    case 429:
      return { status: 429, kind: 'rate_limit', message: 'Too many requests. Please wait a moment and try again.' }
    case 503:
      return { status: 503, kind: 'admission', message: serverMessage ?? 'Provisioning is temporarily paused by the Admission Gate.' }
    default:
      return { status: res.status, kind: 'unknown', message: serverMessage ?? fallback }
  }
}
