import PageLayout from '@noerd/react/components/page/PageLayout'
import Button from '@noerd/react/components/ui/Button'
import { useSurface, type Link } from '@noerd/react/hooks'
import { __, cx } from '@noerd/react/runtime'

interface Props {
    title: string
    status: 'unlimited' | 'used_up' | 'over_pace' | 'within_pace'
    message: string
    month: string
    resetsOn: string
    day: number
    days: number
    elapsedPercent: number
    usedPercent: number | null
    usedText: string | null
    spent: string
    limit: string | null
    remaining: string | null
    allowance: string | null
    runsLink: Link
}

export default function AiBudget(props: Props) {
    const { title, status, message, month, resetsOn, day, days, elapsedPercent, usedPercent, usedText, runsLink } = props
    const surface = useSurface()
    const today = __('Now: day :day of :days', { day, days })

    const figures = [
        { label: __('Used'), value: props.spent },
        { label: __('Planned up to today'), value: props.allowance },
        { label: __('Remaining'), value: props.remaining },
        { label: __('Monthly budget'), value: props.limit },
    ].filter((figure) => figure.value !== null)

    return (
        <PageLayout
            title={title}
            tools={
                <Button variant="secondary" icon="chart-column" onClick={() => surface.follow(runsLink)}>
                    {__('AI Usage')}
                </Button>
            }
        >
            <div className="max-w-4xl" data-ai-budget={status}>
                <div className="grid gap-x-8 gap-y-4 sm:grid-cols-[12rem_1fr_4rem]">
                    <div>
                        <h2 className="font-medium text-gray-900">{month}</h2>
                        <p className="mt-1 text-sm text-gray-500">{__('Resets on :date', { date: resetsOn })}</p>
                    </div>

                    {usedPercent === null ? (
                        <p className="text-sm text-gray-500 sm:col-span-2">{today}</p>
                    ) : (
                        <>
                            <div className="pt-1.5">
                                <div className="relative">
                                    <div
                                        role="progressbar"
                                        aria-label={title}
                                        aria-valuemin={0}
                                        aria-valuemax={100}
                                        aria-valuenow={Math.min(usedPercent, 100)}
                                        aria-valuetext={`${usedText}, ${today}`}
                                        className="h-3 overflow-hidden rounded-full bg-gray-200"
                                    >
                                        <div
                                            className={cx('h-full rounded-full', {
                                                'bg-brand-primary': status === 'within_pace',
                                                'bg-amber-500': status === 'over_pace',
                                                'bg-red-600': status === 'used_up',
                                            })}
                                            style={{ width: `${Math.min(usedPercent, 100)}%` }}
                                        />
                                    </div>
                                    <div
                                        aria-hidden="true"
                                        className="absolute -top-1.5 h-6 w-1 -translate-x-1/2 rounded-full bg-gray-900 ring-2 ring-white"
                                        style={{ left: `${elapsedPercent}%` }}
                                    />
                                </div>
                                <div className="mt-3 flex text-sm text-gray-500">
                                    <span aria-hidden="true" className="min-w-0 shrink" style={{ flexBasis: `calc(${elapsedPercent}% - 5rem)` }} />
                                    <span className="w-40 shrink-0 text-center">{today}</span>
                                </div>
                            </div>
                            <p className="text-right text-gray-700 tabular-nums">{usedText}</p>
                        </>
                    )}
                </div>

                <p
                    className={cx('mt-6 text-sm', {
                        'text-gray-600': status === 'unlimited' || status === 'within_pace',
                        'text-amber-800': status === 'over_pace',
                        'text-red-700': status === 'used_up',
                    })}
                >
                    {message}
                </p>

                <dl className="mt-6 grid grid-cols-2 gap-6 border-t border-gray-200 pt-6 sm:grid-cols-4">
                    {figures.map((figure) => (
                        <div key={figure.label}>
                            <dt className="text-sm text-gray-500">{figure.label}</dt>
                            <dd className="mt-1 text-lg font-medium text-gray-900 tabular-nums">{figure.value}</dd>
                        </div>
                    ))}
                </dl>
            </div>
        </PageLayout>
    )
}
