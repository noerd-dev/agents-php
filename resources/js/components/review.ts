import type { BadgeVariant } from '@noerd/react/components/ui/Badge'
import type { DetailData } from '@noerd/react/components/detail/types'

export interface ReviewDocument {
    url: string
    name: string
    kind: 'pdf' | 'image' | 'file'
    thumbnailUrl: string | null
}

export interface ReviewLink {
    label: string
    url: string
}

export interface ReviewConfirmation {
    id: number
    typeLabel: string
    status: string
    statusLabel: string
    isPending: boolean
    mayDecide: boolean
    canApprove: boolean
    summary: string | null
    error: string | null
    details: { label: string; value: string }[]
    hasForm: boolean
    info: { label: string; value: string }[]
    documents: ReviewDocument[]
    prerequisite: { label: string; url: string | null } | null
    subject: ReviewLink | null
    result: ReviewLink | null
}

export interface FormAction {
    name: string
    label: string
    icon: string | null
}

export interface ReviewData {
    confirmation: ReviewConfirmation
    detail: DetailData | null
    formActions: FormAction[]
    urls: { approve: string; reject: string }
}

export function statusVariant(status: string): BadgeVariant {
    return ({ pending: 'warning', approved: 'success', rejected: 'danger' } as Record<string, BadgeVariant>)[status] ?? 'neutral'
}
