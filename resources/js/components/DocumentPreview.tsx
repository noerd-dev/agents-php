import FilePreview from '@noerd/react/components/ui/FilePreview'
import { cx } from '@noerd/react/runtime'
import type { ReviewDocument } from './review'

export default function DocumentPreview({ documents, className }: { documents: ReviewDocument[]; className?: string }) {
    return (
        <div className={cx('flex min-h-0 flex-col gap-4 overflow-y-auto rounded border border-gray-200 bg-gray-50', className)} data-agents-documents="">
            {documents.map((document) => (
                <FilePreview key={document.url} file={document} />
            ))}
        </div>
    )
}
