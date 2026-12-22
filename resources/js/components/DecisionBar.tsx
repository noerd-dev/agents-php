import { useState } from 'react'
import Button from '@noerd/react/components/ui/Button'
import { useSurface } from '@noerd/react/hooks'
import { __ } from '@noerd/react/runtime'
import type { ReviewConfirmation } from './review'

const hidden = { display: 'none' }

export default function DecisionBar({
    confirmation,
    processing,
    messages,
    onApprove,
    onReject,
}: {
    confirmation: ReviewConfirmation
    processing: boolean
    /** Why nothing was saved: a refusal, or the fields still missing. */
    messages: string[]
    onApprove?: () => void
    onReject?: () => void
}) {
    const surface = useSurface()
    const [confirming, setConfirming] = useState(false)

    const reject = (): void => {
        setConfirming(false)
        onReject?.()
    }

    const decides = (): boolean => confirmation.isPending && confirmation.mayDecide

    return (
        <div className="ml-auto flex flex-wrap items-center justify-end gap-2">
            {messages.map((message, index) => (
                <p key={index} className="mr-2 text-sm font-medium text-red-700" role="alert" data-agents-review-error="">
                    {message}
                </p>
            ))}

            {confirmation.subject && (
                <Button variant="secondary" size="md" type="button" onClick={() => surface.follow({ url: confirmation.subject!.url, modal: true })}>
                    {confirmation.subject.label}
                </Button>
            )}
            {confirmation.result && (
                <Button variant="secondary" size="md" type="button" onClick={() => surface.follow({ url: confirmation.result!.url, modal: true })}>
                    {confirmation.result.label}
                </Button>
            )}

            {decides() && (
                <>
                    <Button
                        style={confirming ? undefined : hidden}
                        variant="danger"
                        size="md"
                        type="button"
                        loading={processing}
                        onClick={reject}
                    >
                        {__('Reject')}
                    </Button>
                    <Button style={confirming ? undefined : hidden} variant="ghost" size="md" type="button" onClick={() => setConfirming(false)}>
                        {__('Cancel')}
                    </Button>
                    <Button style={confirming ? hidden : undefined} variant="danger" size="md" icon="x" type="button" onClick={() => setConfirming(true)}>
                        {__('Reject')}
                    </Button>
                    {confirmation.canApprove && (
                        <Button style={confirming ? hidden : undefined} size="md" type="button" loading={processing} onClick={() => onApprove?.()}>
                            {confirmation.hasForm ? __('Save') : __('Approve')}
                        </Button>
                    )}
                </>
            )}
        </div>
    )
}
