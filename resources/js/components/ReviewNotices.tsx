import Button from '@noerd/react/components/ui/Button'
import { useSurface } from '@noerd/react/hooks'
import { __ } from '@noerd/react/runtime'
import type { ReviewConfirmation } from './review'

export default function ReviewNotices({ confirmation }: { confirmation: ReviewConfirmation }) {
    const surface = useSurface()
    const prerequisite = confirmation.prerequisite

    return (
        <div className="shrink-0" data-agents-review-notices="">
            {confirmation.error && (
                <div className="mb-4 rounded-md border border-red-200 bg-red-50 px-4 py-2 text-sm text-red-800" role="alert">
                    {confirmation.error}
                </div>
            )}

            {confirmation.isPending && !confirmation.canApprove && confirmation.mayDecide && (
                <div className="mb-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900" data-agents-unhandled="">
                    {__('The module of this proposal is not installed: it can only be rejected.')}
                </div>
            )}

            {confirmation.summary && <p className="mb-4 text-sm font-medium text-gray-900">{confirmation.summary}</p>}

            {prerequisite && (
                <div className="mb-4 flex flex-wrap items-center gap-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-2 text-sm text-amber-900" data-agents-prerequisite="">
                    <span>{__('Not created yet: :proposal', { proposal: prerequisite.label })}</span>
                    {prerequisite.url && (
                        <Button variant="secondary" type="button" onClick={() => surface.follow({ url: prerequisite.url!, modal: true })}>
                            {__('Review it first')}
                        </Button>
                    )}
                </div>
            )}
        </div>
    )
}
