import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { toast } from 'vue-sonner'
import { csrfHeaders } from './csrf'
import { parseApiError } from './http'

export interface CredentialConnection {
  host: string
  port: number
  database: string
  role: string
  sslMode: string
}

export interface ReadyCredentialPayload {
  revealOnce: true
  databaseResourceId: string
  logicalName?: string
  version: number
  oneTimePassword: string
  notice: string
  connection?: CredentialConnection | null
}

export interface ProvisioningJob {
  clientKey: string
  id: string
  logicalName: string
  generation: number
  status: 'pending_delay' | 'creating' | 'ready' | 'failed'
  secondsLeft: number
  error?: string | null
  credential?: ReadyCredentialPayload | null
}

export const provisioningJobs = reactive<ProvisioningJob[]>([])
export const globalCredential = ref<ReadyCredentialPayload | null>(null)

const pollTimers = new Map<string, ReturnType<typeof setInterval>>()
const delayTimers = new Map<string, ReturnType<typeof setInterval>>()
const dismissTimers = new Map<string, ReturnType<typeof setTimeout>>()

const clearAllTimers = (id: string): void => {
  const poll = pollTimers.get(id)
  if (poll) {
    clearInterval(poll)
    pollTimers.delete(id)
  }
  const delay = delayTimers.get(id)
  if (delay) {
    clearInterval(delay)
    delayTimers.delete(id)
  }
  const dismiss = dismissTimers.get(id)
  if (dismiss) {
    clearTimeout(dismiss)
    dismissTimers.delete(id)
  }
}

export const dismissProvisioningJob = (id: string): void => {
  clearAllTimers(id)
  const idx = provisioningJobs.findIndex((j) => j.id === id)
  if (idx !== -1) provisioningJobs.splice(idx, 1)
}

export const cancelPendingProvisioning = (id: string): void => {
  const job = provisioningJobs.find((j) => j.id === id)
  if (!job || job.status !== 'pending_delay') return
  const name = job.logicalName
  dismissProvisioningJob(id)
  toast.info(`Cancelled creating ${name}.`)
}

export const scheduleAutoDismiss = (id: string, delayMs = 4000): void => {
  const existing = dismissTimers.get(id)
  if (existing) clearTimeout(existing)
  const timer = setTimeout(() => {
    dismissProvisioningJob(id)
  }, delayMs)
  dismissTimers.set(id, timer)
}

export const openJobCredential = (id: string): void => {
  const job = provisioningJobs.find((j) => j.id === id)
  if (job?.credential) {
    globalCredential.value = job.credential
  }
}

export const dismissGlobalCredential = (): void => {
  const targetId = globalCredential.value?.databaseResourceId
  globalCredential.value = null
  if (targetId) {
    dismissProvisioningJob(targetId)
    router.visit(`/databases/${targetId}`)
  }
}

const startPolling = (job: ProvisioningJob): void => {
  const id = job.id
  let attempts = 0
  const maxAttempts = 120
  let inFlight = false

  const check = async (): Promise<void> => {
    if (inFlight) return
    inFlight = true
    attempts += 1
    try {
      const res = await fetch(`/databases/${id}/status`, {
        headers: { Accept: 'application/json' },
      })
      if (!res.ok) return

      const data = (await res.json()) as {
        status: string
        generation: number
        logical_name: string
      }

      if (data.status === 'ready') {
        clearAllTimers(id)
        const credRes = await fetch(`/databases/${id}/initial-credential`, {
          method: 'POST',
          headers: csrfHeaders({ Accept: 'application/json' }),
        })
        if (credRes.ok) {
          job.credential = (await credRes.json()) as ReadyCredentialPayload
        } else {
          job.error = 'Initial password expired. Open the Connect tab to generate a new one.'
        }
        job.status = 'ready'
        job.logicalName = data.logical_name || job.logicalName
        // Reload list only once toast is also ready so UI stays in sync.
        router.reload({ only: ['databases', 'summary', 'auditEvents'] })
        return
      }

      if (data.status === 'outcome_unknown' || data.status === 'failed') {
        clearAllTimers(id)
        job.status = 'failed'
        job.error = `Stopped with status "${data.status}". Check Activity for details.`
        router.reload({ only: ['databases', 'summary', 'auditEvents'] })
        return
      }
    } catch {
      // Transient hiccup; continue polling
    } finally {
      inFlight = false
    }

    if (attempts >= maxAttempts) {
      clearAllTimers(id)
      job.status = 'failed'
      job.error = 'Taking longer than expected. Refresh Databases to check status.'
    }
  }

  void check()
  const timer = setInterval(check, 500)
  pollTimers.set(id, timer)
}

/**
 * Queues a database creation with a 3-second cancel grace window before calling POST /databases.
 */
export const queueDatabaseCreation = (logicalName: string): void => {
  const tempId = `pending-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`
  const job = reactive<ProvisioningJob>({
    clientKey: tempId,
    id: tempId,
    logicalName,
    generation: 1,
    status: 'pending_delay',
    secondsLeft: 3,
    error: null,
    credential: null,
  })
  provisioningJobs.push(job)

  const delayTimer = setInterval(async () => {
    job.secondsLeft -= 1
    if (job.secondsLeft > 0) return

    clearInterval(delayTimer)
    delayTimers.delete(tempId)
    job.status = 'creating'

    const key = `ui-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`
    try {
      const res = await fetch('/databases', {
        method: 'POST',
        headers: csrfHeaders({
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'Idempotency-Key': key,
        }),
        body: JSON.stringify({ logicalName }),
      })

      if (!res.ok) {
        const err = await parseApiError(res, 'Unable to create database.')
        job.status = 'failed'
        job.error = err.message
        return
      }

      const data = (await res.json()) as {
        database_resource_id?: string
        generation?: number
        status?: string
      }

      if (data.database_resource_id) {
        job.id = data.database_resource_id
        job.generation = data.generation ?? 1
        startPolling(job)
        return
      }

      job.status = 'ready'
      router.reload({ only: ['databases', 'summary', 'auditEvents'] })
    } catch {
      job.status = 'failed'
      job.error = 'Network error. Please try again.'
    }
  }, 1000)

  delayTimers.set(tempId, delayTimer)
}
