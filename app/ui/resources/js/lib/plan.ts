export function formatPlanLabel(plan: string | null | undefined): string {
  if (plan === 'founding_50') return 'Pro · Founding 50'
  if (plan === 'pro') return 'Pro'
  return 'Free'
}
