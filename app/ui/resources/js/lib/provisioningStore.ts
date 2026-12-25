import { reactive, ref } from 'vue'
import { router } from '@inertiajs/vue3'
import { csrfHeaders } from './csrf'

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
  id: string
  logicalName: string
  generation: number
  status: 'creating' | 'ready' | 'failed'
  error?: string | null
  credential?: ReadyCredentialPayload | null
}

export const provisioningJobs = reactive<ProvisioningJob[]>([])
export const globalCredential = ref<ReadyCredentialPayload | null>(null)

const timers = new Map<string, ReturnType<typeof setInterval>>()

const stopTimer = (id: string): void => {
  const timer = timers.get(id)
  if (timer) {
    clearInterval(timer)
    timers.delete(id)
  }
}

export const dismissProvisioningJob = (id: string): void => {
  stopTimer(id)
  const idx = provisioningJobs.findIndex((j) => j.id === id)
  if (idx !== -1) provisioningJobs.splice(idx, 1)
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

export const trackProvisioningDatabase = (id: string, generation: number, logicalName: string): void => {
  const existing = provisioningJobs.find((j) => j.id === id)
  if (existing) return

  const job = reactive<ProvisioningJob>({
    id,
    logicalName,
    generation,
    status: 'creating',
    error: null,
    credential: null,
  })
  provisioningJobs.push(job)

  let attempts = 0
  const maxAttempts = 60

  const timer = setInterval(async () => {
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
        stopTimer(id)
        const rotRes = await fetch(`/databases/${id}/rotate`, {
          method: 'POST',
          headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
          body: JSON.stringify({ generation: data.generation || generation }),
        })
        if (rotRes.ok) {
          job.credential = (await rotRes.json()) as ReadyCredentialPayload
        } else {
          job.error = 'Open the Connect tab to generate your password.'
        }
        job.status = 'ready'
        job.logicalName = data.logical_name || logicalName
        router.reload({ only: ['databases', 'summary', 'auditEvents'] })
        return
      }

      if (data.status === 'outcome_unknown' || data.status === 'failed') {
        stopTimer(id)
        job.status = 'failed'
        job.error = `Stopped with status "${data.status}". Check Activity for details.`
        router.reload({ only: ['databases', 'summary', 'auditEvents'] })
        return
      }
    } catch {
      // Transient hiccup; continue polling
    }

    if (attempts >= maxAttempts) {
      stopTimer(id)
      job.status = 'failed'
      job.error = 'Taking longer than expected. Refresh Databases to check status.'
    }
  }, 1000)

  timers.set(id, timer)
}
