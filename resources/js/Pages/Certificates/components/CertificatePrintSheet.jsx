function CertificatePrintSheet({
    schoolName,
    address,
    registrationNumber,
    sessionYear,
    certificateTitle,
    documentNumber,
    studentName,
    fatherName,
    rollNo,
    admNo,
    classSection,
    admDate,
    conduct,
    reason,
    remarks,
    issueDate,
}) {
    return (
        <div
            id="printable-certificate"
            className="relative flex h-full w-full flex-col justify-between overflow-hidden rounded-sm border-8 border-double border-amber-800/80 bg-white p-10 font-serif text-black"
        >
            <div className="absolute right-6 top-5 text-right">
                <p className="font-mono text-[10px] text-gray-500">
                    Cert No: {documentNumber}
                </p>
            </div>

            <div className="space-y-1.5 border-b-2 border-amber-900/40 pb-5 text-center">
                <div className="flex items-center justify-center gap-2 font-sans text-xs font-bold uppercase tracking-widest text-amber-900">
                    <CertificateCrestIcon className="h-5 w-5 shrink-0 text-amber-700" />
                    <span>{schoolName}</span>
                </div>
                <h1 className="font-serif text-3xl font-black uppercase tracking-wider text-amber-950">
                    {certificateTitle}
                </h1>
                <p className="font-sans text-xs italic text-gray-600">
                    {address} &bull; Registered Institution #{registrationNumber}
                </p>
            </div>

            <div className="my-auto space-y-5 py-6 text-justify font-serif text-sm leading-relaxed text-gray-800">
                <p className="text-base">
                    This is to certify that{' '}
                    <strong className="font-sans font-black uppercase text-black underline underline-offset-4">
                        {studentName}
                    </strong>
                    , son / daughter of{' '}
                    <strong className="font-sans font-bold text-black">{fatherName}</strong>,
                    bearing Roll Number{' '}
                    <strong className="font-mono font-bold text-black">{rollNo}</strong> and
                    Admission Number{' '}
                    <strong className="font-mono font-bold text-black">#{admNo}</strong>, was a
                    bonafide student of this institution in{' '}
                    <strong className="font-sans font-bold text-black">{classSection}</strong>{' '}
                    during the academic session{' '}
                    <strong className="font-sans font-bold text-black">{sessionYear}</strong>.
                </p>

                <p>
                    According to the institutional registers, the date of admission was{' '}
                    <strong className="font-mono font-bold text-black">{admDate}</strong>. During
                    their tenure at the institution, their conduct and behavior have been found to be{' '}
                    <strong className="font-bold uppercase text-black underline underline-offset-2">
                        {conduct}
                    </strong>
                    .
                    {reason && (
                        <span>
                            {' '}
                            The certificate is issued upon formal request for the purpose of{' '}
                            <strong>{reason}</strong>.
                        </span>
                    )}
                </p>

                {remarks && (
                    <p className="text-center italic text-gray-700">&ldquo;{remarks}&rdquo;</p>
                )}

                <p>
                    All institutional library assets, laboratory apparatus, and financial dues stand
                    fully cleared as of this date. We wish them grand success in all future
                    educational pursuits and career endeavors.
                </p>
            </div>

            <div className="grid grid-cols-3 items-end border-t border-gray-300 pt-6 font-sans text-xs">
                <div className="text-left">
                    <div className="inline-block space-y-1 text-center">
                        <p className="font-mono text-xs font-bold text-black">{issueDate}</p>
                        <div className="w-36 border-t-2 border-black pt-1">
                            <span className="font-semibold text-gray-700">Date of Issue</span>
                        </div>
                    </div>
                </div>

                <div className="flex justify-center">
                    <div className="flex h-20 w-20 items-center justify-center rounded-full border-2 border-dashed border-gray-400 text-center text-[10px] font-bold uppercase tracking-widest text-gray-400">
                        Official
                        <br />
                        Seal
                    </div>
                </div>

                <div className="flex justify-end gap-8 text-center">
                    <div className="space-y-1">
                        <div className="h-7 w-28 border-b-2 border-black" />
                        <span className="block font-semibold text-gray-700">Class Incharge</span>
                    </div>
                    <div className="space-y-1">
                        <div className="h-7 w-32 border-b-2 border-black" />
                        <span className="block font-bold text-black">Principal / Head</span>
                    </div>
                </div>
            </div>
        </div>
    );
}