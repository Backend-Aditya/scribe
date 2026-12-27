import type { SVGAttributes } from 'react';

/**
 * An S whose middle stroke is a marked line of text.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg {...props} viewBox="0 0 32 32" xmlns="http://www.w3.org/2000/svg">
            <path d="M7 4h18v5H12v5H7zM25 28H7v-5h13v-5h5z" />
            <path d="M3 13h26v6H3z" fill="var(--color-marker-1)" />
        </svg>
    );
}
