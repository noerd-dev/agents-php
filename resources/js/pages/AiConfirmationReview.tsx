import { useState } from 'react'
import ModalTitle from '@noerd/react/components/detail/ModalTitle'
import NoerdDetail from '@noerd/react/components/detail/NoerdDetail'
import { useCustomPage, useSetupForm, useSurface, type CustomPageProps, type RecordForm } from '@noerd/react/hooks'
import SetupPage from '@noerd/react/components/setup/SetupPage'
import Badge from '@noerd/react/components/ui/Badge'
import Button from '@noerd/react/components/ui/Button'
import { __ } from '@noerd/react/runtime'
import DecisionBar from '../components/DecisionBar'
import DocumentPreview from '../components/DocumentPreview'
import ReviewNotices from '../components/ReviewNotices'
import ReviewPairs from '../components/ReviewPairs'
import { statusVariant, type FormAction, type ReviewData } from '../components/review'

export default function AiConfirmationReview({ review, custom }: { review: ReviewData; custom: CustomPageProps<'fill'> }) {
    const page = useCustomPage<{ fill: Record<string, unknown> }>(custom)
    const surface = useSurface()
    const decision = useSetupForm({}, surface)
    const confirmation = review.confirmation
    const [actionRunning, setActionRunning] = useState<string | null>(null)

    function decided(done: boolean): void {
        if (done && surface.kind !== 'page') {
            surface.close()
        }
    }

    async function approve(form: RecordForm | null): Promise<void> {
        decided(form === null ? await decision.send('post', review.urls.approve) : await form.save())
    }

    const reject = async (): Promise<void> => decided(await decision.send('post', review.urls.reject))

    /** A button of the handler: it fills the form, nothing is saved. */
    async function runAction(form: RecordForm, action: FormAction): Promise<void> {
        setActionRunning(action.name)

        await form.fillFrom((values) => page.fill.run({ action: action.name, values }))

        setActionRunning(null)
    }

    function messages(form: RecordForm | null): string[] {
        const list = Object.values(page.fill.errors ?? {}).map((found) => (Array.isArray(found) ? found[0] : found))
        const refusal = form?.refusal ?? decision.refusal

        if (refusal) {
            list.push(refusal)
        }

        const missing = form?.errors.review?.[0]

        if (missing) {
            list.push(missing)
        }

        return list
    }

    if (review.detail) {
        return (
            <NoerdDetail
                detail={review.detail}
                header={
                    <ModalTitle>
                        {confirmation.typeLabel}{' '}
                        <Badge className="ml-2" variant={statusVariant(confirmation.status)}>
                            {confirmation.statusLabel}
                        </Badge>
                    </ModalTitle>
                }
                actions={({ form }) => (
                    <>
                        <ReviewNotices confirmation={confirmation} />

                        {confirmation.documents.length > 0 && <DocumentPreview documents={confirmation.documents} className="mb-6 h-[60vh]" />}

                        <p className="mb-4 text-xs text-gray-500">{__('Highlighted fields were proposed by the agent. Check them, correct what is wrong, then save.')}</p>

                        {confirmation.info.length > 0 && <ReviewPairs pairs={confirmation.info} className="mb-4 rounded-lg bg-gray-50 p-4" />}

                        {review.formActions.length > 0 && (
                            <div className="mb-4 flex flex-wrap gap-2" data-agents-form-actions="">
                                {review.formActions.map((action) => (
                                    <Button
                                        key={action.name}
                                        variant="secondary"
                                        type="button"
                                        icon={action.icon}
                                        loading={actionRunning === action.name}
                                        busy={actionRunning !== null}
                                        onClick={() => void runAction(form, action)}
                                    >
                                        {action.label}
                                    </Button>
                                ))}
                            </div>
                        )}
                    </>
                )}
                footer={({ form }) => (
                    <DecisionBar
                        confirmation={confirmation}
                        processing={form.processing || decision.processing}
                        messages={messages(form)}
                        onApprove={() => void approve(form)}
                        onReject={() => void reject()}
                    />
                )}
            />
        )
    }

    return (
        <SetupPage
            title={confirmation.typeLabel}
            footer={
                <DecisionBar
                    confirmation={confirmation}
                    processing={decision.processing}
                    messages={messages(null)}
                    onApprove={() => void approve(null)}
                    onReject={() => void reject()}
                />
            }
        >
            <div className="mb-4">
                <Badge variant={statusVariant(confirmation.status)}>{confirmation.statusLabel}</Badge>
            </div>

            <ReviewNotices confirmation={confirmation} />

            {confirmation.details.length > 0 && <ReviewPairs pairs={confirmation.details} className="rounded-lg bg-white p-6 shadow-xs" />}
        </SetupPage>
    )
}
