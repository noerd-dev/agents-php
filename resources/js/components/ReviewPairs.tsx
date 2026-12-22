import { cx } from '@noerd/react/runtime'

export default function ReviewPairs({ pairs, className }: { pairs: { label: string; value: string }[]; className?: string }) {
    return (
        <dl className={cx('grid grid-cols-1 gap-x-6 gap-y-2 sm:grid-cols-2', className)}>
            {pairs.map((pair, index) => (
                <div key={index}>
                    <dt className="text-xs font-medium tracking-wide text-gray-500 uppercase">{pair.label}</dt>
                    <dd className="mt-0.5 text-sm text-gray-900">{pair.value}</dd>
                </div>
            ))}
        </dl>
    )
}
