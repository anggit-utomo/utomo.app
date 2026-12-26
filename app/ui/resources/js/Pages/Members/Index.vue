<script setup lang="ts">
import { router } from '@inertiajs/vue3'
import { computed, ref } from 'vue'
import { toast } from 'vue-sonner'
import { csrfHeaders } from '@/lib/csrf'
import { formatFullTimestamp, formatRelativeTimestamp } from '@/lib/format'
import { parseApiError } from '@/lib/http'
import { formatPlanLabel } from '@/lib/plan'
import { Alert, AlertDescription } from '@/components/ui/alert'
import {
  AlertDialog,
  AlertDialogAction,
  AlertDialogCancel,
  AlertDialogContent,
  AlertDialogDescription,
  AlertDialogFooter,
  AlertDialogHeader,
  AlertDialogTitle,
} from '@/components/ui/alert-dialog'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Spinner } from '@/components/ui/spinner'
import {
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeader,
  TableRow,
} from '@/components/ui/table'
import CopyButton from '../../Components/CopyButton.vue'
import InviteMemberDialog from '../../Components/InviteMemberDialog.vue'
import StatusBadge from '../../Components/StatusBadge.vue'
import AppLayout from '../../Layouts/AppLayout.vue'

interface MemberItem {
  principal_id: string
  email?: string
  role: string
  created_at?: string
}

interface InvitationItem {
  id: string
  invited_email: string
  role: string
  expires_at: string
  status: 'pending' | 'expired'
}

const props = withDefaults(
  defineProps<{
    founding50: { slot_number: number; status: string } | null
    members: MemberItem[]
    membersError?: string | null
    invitations: InvitationItem[]
    currentPrincipalId: string
    currentRole: string
  }>(),
  {
    membersError: null,
  },
)

const inviteDialogOpen = ref(false)
const latestAcceptUrl = ref<string | null>(null)
const removeTarget = ref<MemberItem | null>(null)
const removeDialogOpen = ref(false)
const revokeTarget = ref<InvitationItem | null>(null)
const revokeDialogOpen = ref(false)
const busy = ref(false)

const planLabel = computed(() => formatPlanLabel(props.founding50?.status === 'active' ? 'founding_50' : 'free'))
const canManage = computed(() => props.currentRole === 'owner' || props.currentRole === 'admin')

const onInvited = (payload: { acceptPath?: string }): void => {
  if (payload.acceptPath) {
    latestAcceptUrl.value = `${window.location.origin}${payload.acceptPath}`
  }
  router.reload()
}

const updateRole = async (member: MemberItem, newRole: string): Promise<void> => {
  if (newRole === member.role || busy.value) return
  busy.value = true
  try {
    const res = await fetch(`/members/${member.principal_id}/role`, {
      method: 'POST',
      headers: csrfHeaders({ 'Content-Type': 'application/json', Accept: 'application/json' }),
      body: JSON.stringify({ role: newRole }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to update member role.')
      toast.error(err.message)
      return
    }
    toast.success(`Updated role to ${newRole}.`)
    router.reload()
  } catch {
    toast.error('Network error while updating role.')
  } finally {
    busy.value = false
  }
}

const confirmRemove = async (): Promise<void> => {
  const member = removeTarget.value
  if (!member || busy.value) return
  busy.value = true
  try {
    const res = await fetch(`/members/${member.principal_id}/remove`, {
      method: 'POST',
      headers: csrfHeaders({ Accept: 'application/json' }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to remove member.')
      toast.error(err.message)
      return
    }
    toast.success('Member removed.')
    removeDialogOpen.value = false
    removeTarget.value = null
    router.reload()
  } catch {
    toast.error('Network error while removing member.')
  } finally {
    busy.value = false
  }
}

const confirmRevokeInvite = async (): Promise<void> => {
  const inv = revokeTarget.value
  if (!inv || busy.value) return
  busy.value = true
  try {
    const res = await fetch(`/members/invitations/${inv.id}/revoke`, {
      method: 'POST',
      headers: csrfHeaders({ Accept: 'application/json' }),
    })
    if (!res.ok) {
      const err = await parseApiError(res, 'Unable to revoke invitation.')
      toast.error(err.message)
      return
    }
    toast.success(`Revoked invitation for ${inv.invited_email}.`)
    revokeDialogOpen.value = false
    revokeTarget.value = null
    router.reload()
  } catch {
    toast.error('Network error while revoking invitation.')
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <AppLayout active-nav="members" :plan-label="planLabel">
    <div class="flex flex-col gap-6">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex flex-col gap-1">
          <h1 class="text-2xl tracking-[-0.01em] text-foreground">Members</h1>
          <p class="text-sm text-muted-foreground">
            Manage who has access to this workspace.
          </p>
        </div>
        <Button v-if="canManage" @click="inviteDialogOpen = true">Invite member</Button>
      </div>

      <Alert v-if="props.membersError" variant="destructive">
        <AlertDescription>{{ props.membersError }}</AlertDescription>
      </Alert>

      <Alert v-if="latestAcceptUrl" variant="info" class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex min-w-0 flex-1 flex-col gap-1">
          <AlertDescription>
            Share this single-use invitation link (shown once):
          </AlertDescription>
          <span class="truncate font-mono text-xs text-foreground">{{ latestAcceptUrl }}</span>
        </div>
        <CopyButton :value="latestAcceptUrl" label="Copy invitation link" />
      </Alert>

      <!-- Active Members Table -->
      <section class="flex flex-col gap-3">
        <h2 class="text-base text-foreground">Active members</h2>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Member</TableHead>
              <TableHead>Role</TableHead>
              <TableHead>Joined</TableHead>
              <TableHead class="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-for="member in props.members" :key="member.principal_id">
              <TableCell>
                <div class="flex items-center gap-2">
                  <span class="font-mono text-xs">{{ member.email ?? member.principal_id }}</span>
                  <Badge v-if="member.principal_id === props.currentPrincipalId" variant="secondary">You</Badge>
                </div>
              </TableCell>
              <TableCell>
                <Badge :variant="member.role === 'owner' ? 'default' : 'secondary'">
                  {{ member.role === 'owner' ? 'Owner' : member.role.charAt(0).toUpperCase() + member.role.slice(1) }}
                </Badge>
              </TableCell>
              <TableCell class="tabular-nums text-muted-foreground" :title="formatFullTimestamp(member.created_at)">
                {{ formatRelativeTimestamp(member.created_at) }}
              </TableCell>
              <TableCell class="text-right">
                <div
                  v-if="canManage && member.role !== 'owner' && member.principal_id !== props.currentPrincipalId"
                  class="flex flex-wrap items-center justify-end gap-2"
                >
                  <Select :model-value="member.role" @update:model-value="(v) => updateRole(member, String(v))">
                    <SelectTrigger class="h-8 w-[120px]">
                      <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                      <SelectGroup>
                        <SelectItem value="member">Member</SelectItem>
                        <SelectItem value="admin">Admin</SelectItem>
                      </SelectGroup>
                    </SelectContent>
                  </Select>
                  <Button
                    variant="destructive"
                    size="sm"
                    @click="removeTarget = member; removeDialogOpen = true"
                  >
                    Remove
                  </Button>
                </div>
                <span v-else class="text-xs text-muted-foreground">—</span>
              </TableCell>
            </TableRow>
            <TableRow v-if="props.members.length === 0">
              <TableCell colspan="4" class="py-6 text-center text-muted-foreground">
                No members found.
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </section>

      <!-- Pending Invitations Table -->
      <section class="flex flex-col gap-3">
        <h2 class="text-base text-foreground">Pending invitations</h2>
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Email</TableHead>
              <TableHead>Role</TableHead>
              <TableHead>Expires</TableHead>
              <TableHead>Status</TableHead>
              <TableHead class="text-right">Actions</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-for="inv in props.invitations" :key="inv.id">
              <TableCell class="font-mono text-xs">{{ inv.invited_email }}</TableCell>
              <TableCell class="text-muted-foreground">{{ inv.role.charAt(0).toUpperCase() + inv.role.slice(1) }}</TableCell>
              <TableCell class="tabular-nums text-muted-foreground" :title="formatFullTimestamp(inv.expires_at)">
                {{ formatRelativeTimestamp(inv.expires_at) }}
              </TableCell>
              <TableCell>
                <StatusBadge
                  :badge="
                    inv.status === 'expired'
                      ? { key: 'expired', label: 'Expired', tone: 'destructive', description: 'Invitation expired.' }
                      : { key: 'pending', label: 'Pending', tone: 'warning', description: 'Awaiting acceptance.' }
                  "
                />
              </TableCell>
              <TableCell class="text-right">
                <Button
                  v-if="canManage"
                  variant="destructive"
                  size="sm"
                  :disabled="busy"
                  @click="revokeTarget = inv; revokeDialogOpen = true"
                >
                  Revoke
                </Button>
                <span v-else class="text-xs text-muted-foreground">—</span>
              </TableCell>
            </TableRow>
            <TableRow v-if="props.invitations.length === 0">
              <TableCell colspan="5" class="py-6 text-center text-muted-foreground">
                No pending invitations.
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </section>
    </div>

    <InviteMemberDialog
      :open="inviteDialogOpen"
      @update:open="inviteDialogOpen = $event"
      @invited="onInvited"
    />

    <AlertDialog :open="removeDialogOpen" @update:open="removeDialogOpen = $event">
      <AlertDialogContent v-if="removeTarget">
        <AlertDialogHeader>
          <AlertDialogTitle>Remove member</AlertDialogTitle>
          <AlertDialogDescription>
            This revokes workspace access for {{ removeTarget.email ?? removeTarget.principal_id }}.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="busy" @click="removeDialogOpen = false">Cancel</AlertDialogCancel>
          <AlertDialogAction variant="destructive" :disabled="busy" @click="confirmRemove">
            <Spinner v-if="busy" data-icon="inline-start" />
            <span>{{ busy ? 'Removing…' : 'Remove member' }}</span>
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <AlertDialog :open="revokeDialogOpen" @update:open="revokeDialogOpen = $event">
      <AlertDialogContent v-if="revokeTarget">
        <AlertDialogHeader>
          <AlertDialogTitle>Revoke invitation</AlertDialogTitle>
          <AlertDialogDescription>
            This invalidates the invitation link sent to {{ revokeTarget.invited_email }}. They will need a new invite to join.
          </AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="busy" @click="revokeDialogOpen = false">Cancel</AlertDialogCancel>
          <AlertDialogAction variant="destructive" :disabled="busy" @click="confirmRevokeInvite">
            <Spinner v-if="busy" data-icon="inline-start" />
            <span>{{ busy ? 'Revoking…' : 'Revoke invitation' }}</span>
          </AlertDialogAction>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </AppLayout>
</template>
