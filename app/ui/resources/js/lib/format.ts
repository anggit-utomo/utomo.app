export interface BadgeMeta {
  key: string
  label: string
  tone: 'neutral' | 'positive' | 'warning' | 'destructive'
  description: string
}

export function formatRelativeTimestamp(iso: string | null | undefined): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso

  const diffSeconds = Math.round((Date.now() - date.getTime()) / 1000)
  const abs = Math.abs(diffSeconds)

  if (abs < 45) return diffSeconds >= 0 ? 'just now' : 'in a moment'
  if (abs < 3600) {
    const mins = Math.round(abs / 60)
    return diffSeconds >= 0 ? `${mins}m ago` : `in ${mins}m`
  }
  if (abs < 86400) {
    const hrs = Math.round(abs / 3600)
    return diffSeconds >= 0 ? `${hrs}h ago` : `in ${hrs}h`
  }
  if (abs < 604800) {
    const days = Math.round(abs / 86400)
    return diffSeconds >= 0 ? `${days}d ago` : `in ${days}d`
  }

  return date.toLocaleDateString(undefined, {
    year: 'numeric',
    month: 'short',
    day: 'numeric',
  })
}

export function formatFullTimestamp(iso: string | null | undefined): string {
  if (!iso) return '—'
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return iso
  return date.toISOString().replace('T', ' ').replace(/\.\d{3}Z$/, ' UTC')
}

export function outcomeBadgeMeta(outcome: string): BadgeMeta {
  const normalized = outcome.toLowerCase()
  if (normalized === 'succeeded' || normalized === 'success' || normalized === 'ok') {
    return {
      key: 'succeeded',
      label: 'Succeeded',
      tone: 'positive',
      description: 'Operation completed and was recorded.',
    }
  }
  if (normalized === 'denied' || normalized === 'forbidden' || normalized === 'rejected') {
    return {
      key: 'denied',
      label: 'Denied',
      tone: 'destructive',
      description: 'Operation was rejected by policy or authorization.',
    }
  }
  if (normalized === 'failed' || normalized === 'error') {
    return {
      key: 'failed',
      label: 'Failed',
      tone: 'destructive',
      description: 'Operation failed during execution.',
    }
  }
  return {
    key: normalized || 'unknown',
    label: outcome || 'Unknown',
    tone: 'warning',
    description: 'Recorded event outcome.',
  }
}
