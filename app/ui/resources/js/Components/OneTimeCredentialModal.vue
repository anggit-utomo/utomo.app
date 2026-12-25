<script setup lang="ts">
import { Download } from 'lucide-vue-next'
import { computed } from 'vue'
import { DialogContent, DialogDescription, DialogOverlay, DialogPortal, DialogRoot, DialogTitle } from 'reka-ui'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import CopyButton from './CopyButton.vue'

interface CredentialConnection {
  host: string
  port: number
  database: string
  role: string
  sslMode: string
}

interface CredentialPayload {
  revealOnce: true
  databaseResourceId: string
  logicalName?: string
  version: number
  oneTimePassword: string
  notice: string
  connection?: CredentialConnection | null
}

const props = defineProps<{
  credential: CredentialPayload | null
  title?: string
}>()

const emit = defineEmits<{
  dismiss: []
}>()

const fullUri = computed(() => {
  const c = props.credential?.connection
  if (!c || !props.credential) return null
  return `postgresql://${c.role}:${props.credential.oneTimePassword}@${c.host}:${c.port}/${c.database}?sslmode=${c.sslMode}`
})

const downloadCredentials = (): void => {
  const cred = props.credential
  if (!cred) return

  const lines = [
    'utomo.app PostgreSQL Credentials',
    'IMPORTANT: Shown once — do NOT commit this file to git.',
    '------------------------------------------------------------',
    `Database label : ${cred.logicalName ?? cred.databaseResourceId}`,
    `Version        : v${cred.version}`,
  ]

  if (cred.connection && fullUri.value) {
    lines.push(
      `Host           : ${cred.connection.host}`,
      `Port           : ${cred.connection.port}`,
      `Database       : ${cred.connection.database}`,
      `Role           : ${cred.connection.role}`,
      `Password       : ${cred.oneTimePassword}`,
      `SSL mode       : ${cred.connection.sslMode}`,
      '',
      `Connection URI : ${fullUri.value}`,
    )
  } else {
    lines.push(`Password       : ${cred.oneTimePassword}`)
  }

  const safeName = (cred.logicalName || cred.databaseResourceId)
    .toLowerCase()
    .replace(/[^a-z0-9._-]+/g, '-')
    .replace(/^-+|-+$/g, '') || 'database'

  const blob = new Blob([`${lines.join('\n')}\n`], { type: 'text/plain;charset=utf-8' })
  const url = URL.createObjectURL(blob)
  const link = document.createElement('a')
  link.href = url
  link.download = `${safeName}-credentials.txt`
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}
</script>

<template>
  <DialogRoot :open="credential !== null">
    <DialogPortal>
      <DialogOverlay class="fixed inset-0 z-40 bg-black/30 backdrop-blur-[2px]" />
      <DialogContent
        class="fixed top-1/2 left-1/2 z-50 flex max-h-[90vh] w-[calc(100vw-2rem)] max-w-[520px] -translate-x-1/2 -translate-y-1/2 flex-col gap-4 overflow-y-auto rounded-lg bg-card p-5 shadow-modal"
        @pointer-down-outside.prevent
        @escape-key-down.prevent
        @interact-outside.prevent
      >
        <template v-if="credential">
          <div class="flex flex-col gap-1">
            <div class="flex flex-wrap items-center gap-2">
              <DialogTitle class="text-base text-foreground">
                {{ title ?? (credential.logicalName ? `${credential.logicalName} is ready` : 'Save your new password') }}
              </DialogTitle>
              <Badge variant="secondary" class="tabular-nums">v{{ credential.version }}</Badge>
            </div>
            <DialogDescription class="text-sm text-muted-foreground">
              Copy your credentials now before closing this dialog.
            </DialogDescription>
          </div>

          <Alert class="bg-warning-bg text-warning-fg">
            <AlertDescription>
              {{ credential.notice || 'Copy your password now — it is shown only once and cannot be retrieved after closing.' }}
            </AlertDescription>
          </Alert>

          <div class="flex flex-col gap-2 text-sm">
            <div v-if="fullUri" class="flex flex-col gap-1">
              <span class="text-xs text-muted-foreground">Connection string</span>
              <div class="flex items-center justify-between gap-2 rounded-md bg-muted px-3 py-2">
                <code class="truncate font-mono text-xs text-foreground">{{ fullUri }}</code>
                <CopyButton :value="fullUri" label="Copy full connection string" />
              </div>
            </div>

            <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
              <span class="text-xs text-muted-foreground">Password</span>
              <div class="flex min-w-0 items-center gap-1">
                <code class="truncate font-mono text-xs text-foreground">{{ credential.oneTimePassword }}</code>
                <CopyButton :value="credential.oneTimePassword" label="Copy password" />
              </div>
            </div>

            <template v-if="credential.connection">
              <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                <span class="text-xs text-muted-foreground">Host</span>
                <div class="flex min-w-0 items-center gap-1">
                  <code class="truncate font-mono text-xs">{{ credential.connection.host }}</code>
                  <CopyButton :value="credential.connection.host" label="Copy host" />
                </div>
              </div>
              <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                <span class="text-xs text-muted-foreground">Port</span>
                <div class="flex items-center gap-1">
                  <code class="font-mono text-xs tabular-nums">{{ credential.connection.port }}</code>
                  <CopyButton :value="String(credential.connection.port)" label="Copy port" />
                </div>
              </div>
              <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                <span class="text-xs text-muted-foreground">Database</span>
                <div class="flex min-w-0 items-center gap-1">
                  <code class="truncate font-mono text-xs">{{ credential.connection.database }}</code>
                  <CopyButton :value="credential.connection.database" label="Copy database name" />
                </div>
              </div>
              <div class="flex items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                <span class="text-xs text-muted-foreground">Role</span>
                <div class="flex min-w-0 items-center gap-1">
                  <code class="truncate font-mono text-xs">{{ credential.connection.role }}</code>
                  <CopyButton :value="credential.connection.role" label="Copy role" />
                </div>
              </div>
            </template>
          </div>

          <div class="flex flex-col-reverse gap-2 pt-2 sm:flex-row sm:items-center sm:justify-between">
            <Button type="button" variant="outline" @click="downloadCredentials">
              <Download data-icon="inline-start" />
              <span>Download .txt</span>
            </Button>
            <Button @click="emit('dismiss')">
              I have saved these credentials
            </Button>
          </div>
        </template>
      </DialogContent>
    </DialogPortal>
  </DialogRoot>
</template>
