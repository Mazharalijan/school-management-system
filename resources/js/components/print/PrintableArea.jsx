import React from 'react';
import { createPortal } from 'react-dom';

/**
 * Renders a printable sheet on screen and mirrors it into a body-level portal.
 * While printing, the stylesheet in app.css hides every other body child, so only
 * the sheet reaches the paper/PDF (no page content bleeding behind modals).
 *
 * @param {{ children: React.ReactNode, className?: string, page?: string, margin?: string, screen?: boolean }} props
 */
export default function PrintableArea({ children, className = '', page = 'A4 portrait', margin = '10mm', screen = true }) {
    return (
        <>
            {screen && <div className={className}>{children}</div>}
            {typeof document !== 'undefined' &&
                createPortal(
                    <div className="print-portal">
                        <style>{`@media print { @page { size: ${page}; margin: ${margin}; } }`}</style>
                        {children}
                    </div>,
                    document.body
                )}
        </>
    );
}
