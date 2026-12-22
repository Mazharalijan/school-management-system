import React, { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { X, Printer, Award, User, BookOpen } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export default function DmcPrintModal({ isOpen, onClose, student, classDetails, examTerm, papers, teacher }) {
  if (!isOpen || !student) return null;

  const { system_settings: systemSettings = {} } = usePage().props;
  const [printCount, setPrintCount] = useState(1);
  const [copyLabel, setCopyLabel] = useState('ORIGINAL');
  const [logoError, setLogoError] = useState(false);
  const [photoError, setPhotoError] = useState(false);

  const studentResult = student.result;

  const handlePrint = async () => {
    if (studentResult?.id) {
      try {
        const res = await fetch(`/marks/dmc/${studentResult.id}/print`, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
          },
          body: JSON.stringify({ printer_type: 'standard' }),
        });
        if (res.ok) {
          const data = await res.json();
          setPrintCount(data.print_count);
          setCopyLabel(data.copy_label);
        }
      } catch (err) {
        console.error('DMC print log error:', err);
      }
    }
    setTimeout(() => {
      window.print();
    }, 200);
  };

  const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    try {
      const d = new Date(dateStr);
      if (isNaN(d.getTime())) return dateStr;
      const day = String(d.getDate()).padStart(2, '0');
      const month = String(d.getMonth() + 1).padStart(2, '0');
      const year = d.getFullYear();
      return `${day}-${month}-${year}`;
    } catch {
      return dateStr;
    }
  };

  const totalObtained = papers.reduce((sum, p) => {
    const key = p.subject_id || p.id;
    const isAbsent = !!student.absent?.[key] || !!student.absent?.[p.id];
    if (isAbsent) return sum;
    const val = Number(student.marks?.[key] ?? student.marks?.[p.id] ?? 0);
    return sum + (isNaN(val) ? 0 : val);
  }, 0);

  const grandTotal = papers.reduce((sum, p) => sum + (Number(p.total_marks) || 100), 0);
  const percentage = grandTotal > 0 ? ((totalObtained / grandTotal) * 100).toFixed(1) : 0;
  
  const calculateGrade = (pct) => {
    if (pct >= 90) return 'A+';
    if (pct >= 80) return 'A';
    if (pct >= 70) return 'B';
    if (pct >= 60) return 'C';
    if (pct >= 50) return 'D';
    if (pct >= 33) return 'E';
    return 'F';
  };

  const grade = studentResult?.grade || calculateGrade(Number(percentage));
  const studentName = student.name || 'Student';
  const fatherName = student.guardian_name || student.father_name || '-';
  const admissionNo = student.admission_number || student.adm_no || '-';
  const rollNo = student.roll_no || student.roll_number || admissionNo || `#${student.id}`;
  const dob = formatDate(student.date_of_birth);
  const className = `${classDetails?.name || 'Class'}${student.section_name ? ` - ${student.section_name}` : ''}`;
  const studentPhoto = student.photo_url || (student.photo_path ? `/storage/${student.photo_path}` : null);
  const schoolLogo = systemSettings?.logo_url || (systemSettings?.logo_path ? `/storage/${systemSettings.logo_path}` : null);

  const schoolName = systemSettings?.school_name || 'GOVERNMENT PRIMARY SCHOOL';
  const schoolAddress = systemSettings?.address || 'District Charsadda';
  const schoolTagline = systemSettings?.school_tagline || 'Elementary & Secondary Education';
  const sessionTitle = examTerm?.name || 'Annual Examination';
  const sessionYear = examTerm?.session_year || systemSettings?.current_session_year || new Date().getFullYear();

  const totalStudents = student.total_students || '-';
  const position = studentResult?.position_in_class || 'N/A';
  const remarks = studentResult?.teacher_remarks || (Number(percentage) >= 33 ? 'Passed' : 'Failed');

  return (
    <div className="fixed inset-0 z-50 bg-background/80 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4 overflow-y-auto">
      {/* Dynamic Paper Adjustment & Print Styling */}
      <style>{`
        @page {
          size: auto;
          margin: 10mm;
        }
        @media print {
          body * {
            visibility: hidden;
          }
          #printable-dmc, #printable-dmc * {
            visibility: visible;
          }
          #printable-dmc {
            position: absolute;
            left: 0;
            top: 0;
            width: 100% !important;
            min-height: 268mm !important;
            height: 100% !important;
            max-height: 100% !important;
            padding: 0 !important;
            margin: 0 !important;
            overflow: hidden !important;
            box-sizing: border-box !important;
            page-break-after: avoid !important;
            page-break-inside: avoid !important;
            break-inside: avoid !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
          }
          .dmc-frame-container {
            width: 100% !important;
            min-height: 268mm !important;
            height: 100% !important;
            max-height: 100% !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
            box-sizing: border-box !important;
            border: 2px solid #000000 !important;
            padding: 24px 28px !important;
            overflow: hidden !important;
          }
          .dmc-content-container {
            height: 100% !important;
            display: flex !important;
            flex-direction: column !important;
            justify-content: space-between !important;
            flex: 1 1 auto !important;
          }
          .dmc-marks-table {
            width: 100% !important;
            border-collapse: collapse !important;
          }
          .dmc-marks-table thead tr {
            background-color: #f3f4f6 !important;
          }
          .dmc-marks-table th,
          .dmc-marks-table td {
            vertical-align: middle !important;
          }
        }
      `}</style>

      <div className="bg-card text-card-foreground rounded-sm max-w-4xl w-full border border-border shadow-2xl overflow-hidden flex flex-col my-4 print:border-none print:shadow-none print:m-0 print:p-0">
        
        {/* Modal Toolbar (Hidden during print) */}
        <div className="p-3.5 border-b border-border flex items-center justify-between bg-card text-foreground print:hidden">
          <div className="flex items-center gap-2">
            <Award className="w-4 h-4 text-primary" />
            <span className="text-xs font-bold">Official Detailed Marks Certificate (DMC) Preview</span>
          </div>
          <div className="flex items-center gap-2">
            <Badge
              variant="outline"
              className={cn(
                "font-mono font-bold text-xs px-2.5 py-1",
                printCount === 1
                  ? "bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300 border-emerald-300"
                  : "bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border-amber-300"
              )}
            >
              {copyLabel} (Print #{printCount})
            </Badge>
            <button 
              onClick={handlePrint} 
              className="px-3.5 py-1.5 rounded-xs bg-primary hover:bg-primary/90 text-primary-foreground font-bold text-xs flex items-center gap-1.5 shadow-xs transition-all"
            >
              <Printer className="w-3.5 h-3.5" /> Print Certificate
            </button>
            <button onClick={onClose} className="p-1 rounded-xs text-muted-foreground hover:text-foreground hover:bg-muted transition-colors">
              <X className="w-5 h-5" />
            </button>
          </div>
        </div>

        {/* Printable Certificate Page */}
        <div id="printable-dmc" className="p-4 sm:p-6 bg-white text-black font-serif relative overflow-hidden print:p-0 print:m-0 print:border-none print:shadow-none min-h-[270mm] max-w-[210mm] w-full mx-auto flex flex-col justify-between">
          
          {/* Framed Container */}
          <div className="dmc-frame-container border-2 border-black p-5 sm:p-7 relative overflow-hidden flex-1 flex flex-col justify-between">
            
            {/* Watermark Emblem */}
            <div className="absolute inset-0 flex items-center justify-center pointer-events-none opacity-[0.05] select-none z-0">
              {schoolLogo && !logoError ? (
                <img src={schoolLogo} alt="" onError={() => setLogoError(true)} className="w-64 h-64 object-contain grayscale" />
              ) : (
                <svg viewBox="0 0 200 200" className="w-72 h-72 text-black fill-current" xmlns="http://www.w3.org/2000/svg">
                  <circle cx="100" cy="100" r="90" fill="none" stroke="currentColor" strokeWidth="3" strokeDasharray="6,4" />
                  <circle cx="100" cy="100" r="76" fill="none" stroke="currentColor" strokeWidth="2" />
                  <path d="M100 35 L108 55 L130 55 L112 68 L118 88 L100 75 L82 88 L88 68 L70 55 L92 55 Z" />
                  <path d="M55 135 C 55 105, 145 105, 145 135" fill="none" stroke="currentColor" strokeWidth="2.5" />
                  <text x="100" y="155" textAnchor="middle" fontSize="10" fontWeight="bold" letterSpacing="1.5">ACADEMIC EVALUATION</text>
                </svg>
              )}
            </div>

            <div className="dmc-content-container relative z-10 h-full flex flex-col justify-between flex-1">
              {/* 1. TOP BLOCK: HEADER & STUDENT DETAILS */}
              <div className="dmc-top-block shrink-0">
                {/* Header */}
                <div className="flex items-center justify-between gap-4 pb-3 sm:pb-4 print:pb-3">
                  <div className="w-28 sm:w-32 flex flex-col items-center text-center shrink-0 print:w-30">
                    {schoolLogo && !logoError ? (
                      <img src={schoolLogo} alt="" onError={() => setLogoError(true)} className="h-14 w-14 sm:h-16 sm:w-16 object-contain mb-1 print:h-16 print:w-16" />
                    ) : (
                      <div className="h-14 w-14 sm:h-16 sm:w-16 flex flex-col items-center justify-center text-black mb-1 print:h-16 print:w-16">
                        <BookOpen className="w-11 h-11 sm:w-13 sm:h-13 stroke-[1.6] print:w-13 print:h-13" />
                      </div>
                    )}
                    <div className="text-[10px] sm:text-xs font-sans font-black uppercase tracking-tight text-black leading-none print:text-xs">
                      {systemSettings?.registration_number ? `REG #${systemSettings.registration_number}` : 'KPESED'}
                    </div>
                    <div className="text-[8.5px] sm:text-[9px] font-sans text-gray-700 font-semibold leading-tight mt-0.5 max-w-[125px] line-clamp-1 print:text-[8.5px]">
                      {schoolTagline}
                    </div>
                  </div>

                  <div className="flex-1 text-center px-2 min-w-0">
                    <h1 className="text-base sm:text-xl md:text-2xl font-black uppercase tracking-wide text-black font-serif leading-tight truncate max-w-full print:text-2xl print:leading-tight">
                      {schoolName}
                    </h1>
                    <p className="text-xs sm:text-sm font-bold text-gray-800 font-sans leading-tight mt-0.5 print:text-xs">
                      {schoolAddress}
                    </p>
                    
                    <div className="my-1.5 print:my-1.5">
                      <span className="inline-block px-4 py-0.5 rounded-full bg-gray-200/90 border border-gray-400 text-[11px] sm:text-xs font-bold text-black uppercase tracking-wider font-sans leading-tight print:text-[11px] print:py-0.5">
                        {sessionTitle}, {sessionYear}
                      </span>
                    </div>

                    <h2 className="text-sm sm:text-base md:text-lg font-black text-black font-serif tracking-[0.2em] uppercase pt-1 leading-tight print:text-lg">
                      Detailed Marks Certificate
                    </h2>
                  </div>

                  <div className="w-28 sm:w-32 flex flex-col items-end shrink-0 print:w-30">
                    <div className="w-24 h-30 sm:w-26 sm:h-32 border-2 border-black bg-white overflow-hidden flex flex-col items-center justify-center relative shadow-xs print:w-26 print:h-32">
                      {studentPhoto && !photoError ? (
                        <img src={studentPhoto} alt="" onError={() => setPhotoError(true)} className="w-full h-full object-cover" />
                      ) : (
                        <div className="flex flex-col items-center justify-center p-1.5 text-center text-gray-400 h-full w-full bg-gray-50">
                          <User className="w-10 h-10 text-gray-400 stroke-1" />
                          <span className="text-[9px] font-sans font-bold text-gray-500 uppercase mt-1">Photo</span>
                        </div>
                      )}
                    </div>
                  </div>
                </div>

                {/* 2. Student Details */}
                <div className="border-t-2 border-b-2 border-black py-3 sm:py-3.5 my-2.5 print:py-3 print:my-2.5 font-sans text-black leading-normal">
                  <div className="flex flex-col gap-y-2.5 sm:gap-y-3 print:gap-y-2.5">
                    {/* Row 1: Name, Class, Roll No */}
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-y-1.5 gap-x-4 items-center">
                      <div className="flex items-baseline min-w-0">
                        <span className="font-bold text-xs sm:text-sm print:text-xs w-20 shrink-0 text-gray-800">Name:</span>
                        <span className="font-black text-xs sm:text-sm md:text-base print:text-[13px] uppercase tracking-wide truncate">{studentName}</span>
                      </div>
                      <div className="flex items-baseline min-w-0">
                        <span className="font-bold text-xs sm:text-sm print:text-xs w-18 shrink-0 text-gray-800">Class:</span>
                        <span className="font-bold text-xs sm:text-sm md:text-base print:text-[13px] truncate">{className}</span>
                      </div>
                      <div className="flex items-baseline min-w-0">
                        <span className="font-bold text-xs sm:text-sm print:text-xs w-18 shrink-0 text-gray-800">Roll No:</span>
                        <span className="font-black text-xs sm:text-sm md:text-base print:text-[13px] font-mono">{rollNo}</span>
                      </div>
                    </div>

                    {/* Row 2: F/Name, DOB, Adm. No */}
                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-y-1.5 gap-x-4 items-center pt-2 sm:pt-2.5 border-t border-gray-300 print:border-gray-400 print:pt-2">
                      <div className="flex items-baseline min-w-0">
                        <span className="font-bold text-xs sm:text-sm print:text-xs w-20 shrink-0 text-gray-800">F/Name:</span>
                        <span className="font-bold text-xs sm:text-sm md:text-base print:text-[13px] uppercase truncate">{fatherName}</span>
                      </div>
                      <div className="flex items-baseline min-w-0">
                        <span className="font-bold text-xs sm:text-sm print:text-xs w-26 shrink-0 text-gray-800">Date of Birth:</span>
                        <span className="font-bold text-xs sm:text-sm md:text-base print:text-[13px] font-mono">{dob}</span>
                      </div>
                      <div className="flex items-baseline min-w-0">
                        <span className="font-bold text-xs sm:text-sm print:text-xs w-18 shrink-0 text-gray-800">Adm. No:</span>
                        <span className="font-black text-xs sm:text-sm md:text-base print:text-[13px] font-mono">{admissionNo}</span>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              {/* 2. MIDDLE BLOCK: MARKS BREAKDOWN TABLE & PERFORMANCE METRICS */}
              <div className="dmc-body-block shrink-0 my-2 print:my-2">
                {/* 3. Table of Marks */}
                <div className="overflow-x-auto">
                  <table className="dmc-marks-table w-full border-collapse border border-black text-xs sm:text-sm print:text-xs font-sans text-black leading-tight">
                    <thead className="bg-gray-100 print:bg-gray-100">
                      <tr className="border-b border-black font-black uppercase text-center text-xs sm:text-sm print:text-xs">
                        <th className="border-r border-black py-2.5 sm:py-3 px-2 w-12 align-middle print:py-3">S.No</th>
                        <th className="border-r border-black py-2.5 sm:py-3 px-3 text-left align-middle print:py-3">Subjects</th>
                        <th className="border-r border-black py-2.5 sm:py-3 px-2 w-24 sm:w-28 align-middle print:py-3">Total Marks</th>
                        <th className="border-r border-black py-2.5 sm:py-3 px-2 w-28 sm:w-32 align-middle print:py-3">Obtained Marks</th>
                        <th className="border-r border-black py-2.5 sm:py-3 px-2 w-24 sm:w-28 align-middle print:py-3">Percentage</th>
                        <th className="py-2.5 sm:py-3 px-2 w-20 sm:w-24 align-middle print:py-3">Status</th>
                      </tr>
                    </thead>
                    <tbody>
                      {papers.map((p, index) => {
                        const key = p.subject_id || p.id;
                        const isAbsent = !!student.absent?.[key] || !!student.absent?.[p.id];
                        const mark = isAbsent ? 'ABS' : (student.marks?.[key] ?? student.marks?.[p.id] ?? 0);
                        const passThreshold = p.passing_marks ?? Math.round(p.total_marks * 0.33);
                        const isPass = !isAbsent && Number(mark) >= passThreshold;
                        const max = Number(p.total_marks) || 100;
                        const subPercent = isAbsent ? 0 : max > 0 ? ((Number(mark) / max) * 100).toFixed(1) : 0;

                        return (
                          <tr key={p.id} className="border-b border-black text-center font-medium">
                            <td className="border-r border-black py-2.5 sm:py-3.5 px-2 print:py-3.5 font-bold align-middle">{index + 1}</td>
                            <td className="border-r border-black py-2.5 sm:py-3.5 px-3 print:py-3.5 text-left font-bold text-xs sm:text-sm print:text-[13px] truncate max-w-[200px] align-middle">
                              {p.subject_name || p.subject?.name || p.name}
                            </td>
                            <td className="border-r border-black py-2.5 sm:py-3.5 px-2 print:py-3.5 font-semibold font-mono text-xs sm:text-sm print:text-[13px] align-middle">{max}</td>
                            <td className="border-r border-black py-2.5 sm:py-3.5 px-2 print:py-3.5 font-black font-mono text-xs sm:text-sm print:text-[13px] align-middle">
                              {isAbsent ? <span className="text-rose-600 font-bold">ABSENT</span> : mark}
                            </td>
                            <td className="border-r border-black py-2.5 sm:py-3.5 px-2 print:py-3.5 font-semibold font-mono text-xs sm:text-sm print:text-[13px] align-middle">
                              {isAbsent ? '0.0%' : `${subPercent}%`}
                            </td>
                            <td className="py-2.5 sm:py-3.5 px-2 print:py-3.5 font-black text-xs sm:text-sm print:text-xs align-middle">
                              <span className={isPass ? 'text-emerald-700' : 'text-rose-700'}>
                                {isPass ? 'PASS' : 'FAIL'}
                              </span>
                            </td>
                          </tr>
                        );
                      })}

                      {/* Total Row */}
                      <tr className="border-t-2 border-black bg-gray-50/90 print:bg-gray-100 font-black text-center text-xs sm:text-sm print:text-xs">
                        <td colSpan={2} className="border-r border-black py-2.5 sm:py-3.5 px-3 print:py-3.5 text-center uppercase tracking-wider font-bold align-middle">
                          Total Marks
                        </td>
                        <td className="border-r border-black py-2.5 sm:py-3.5 px-2 print:py-3.5 font-black font-mono align-middle">
                          {grandTotal}
                        </td>
                        <td className="border-r border-black py-2.5 sm:py-3.5 px-2 print:py-3.5 font-black font-mono align-middle">
                          {totalObtained}
                        </td>
                        <td className="border-r border-black py-2.5 sm:py-3.5 px-2 print:py-3.5 font-black font-mono align-middle">
                          {percentage}%
                        </td>
                        <td className="py-2.5 sm:py-3.5 px-2 print:py-3.5 font-black text-emerald-800 align-middle">
                          {Number(percentage) >= 33 ? 'PASS' : 'FAIL'}
                        </td>
                      </tr>
                    </tbody>
                  </table>
                </div>

                {/* 4. Notes & Summary Row */}
                <p className="text-[10.5px] sm:text-xs print:text-[11px] font-sans text-gray-700 italic mt-2 mb-1.5 leading-none shrink-0">
                  Errors and Omission are Subject to subsequent rectification
                </p>

                <div className="border border-black bg-gray-50/70 py-2 sm:py-2.5 px-3 sm:px-4 text-xs sm:text-sm print:text-xs font-sans font-bold flex flex-wrap items-center justify-between gap-x-4 gap-y-1 mt-1 text-black leading-tight shrink-0">
                  <div>
                    <span className="text-gray-700 font-normal mr-1">Position in Class:</span>
                    <span className="font-black">#{position}</span>
                  </div>
                  <div>
                    <span className="text-gray-700 font-normal mr-1">Out of:</span>
                    <span className="font-black">{totalStudents}</span>
                  </div>
                  <div>
                    <span className="text-gray-700 font-normal mr-1">Grade:</span>
                    <span className="font-black">{grade}</span>
                  </div>
                  <div>
                    <span className="text-gray-700 font-normal mr-1">Percentage:</span>
                    <span className="font-black font-mono">{percentage}%</span>
                  </div>
                  <div>
                    <span className="text-gray-700 font-normal mr-1">Remarks:</span>
                    <span className="font-black italic">{remarks}</span>
                  </div>
                </div>
              </div>

              {/* Spacer with max-height to prevent creating unwanted large gap before signatures */}
              <div className="flex-1 min-h-[16px] max-h-[32px] sm:min-h-[20px] print:min-h-[12px] print:max-h-[24px]" />

              {/* 3. BOTTOM BLOCK: SIGNATURES & VERIFICATION */}
              <div className="dmc-footer-block shrink-0 pt-2 sm:pt-3 print:pt-2">
                {/* 5. Signatures */}
                <div className="flex justify-between items-end pb-2 sm:pb-3 print:pb-2 text-[11px] sm:text-xs print:text-[11px] font-sans text-black">
                  <div className="flex flex-col items-center">
                    <div className="h-8 flex items-end justify-center mb-1 print:h-8">
                      <svg className="w-24 h-7 text-black print:w-24 print:h-7" viewBox="0 0 100 30" fill="none" stroke="currentColor" strokeWidth="1.5" strokeLinecap="round">
                        <path d="M10 20 Q 25 5, 35 22 T 55 12 Q 70 25, 85 10 T 95 18" />
                      </svg>
                    </div>
                    <div className="border-t border-black pt-1 w-36 text-center">
                      <p className="font-bold">Class Teacher</p>
                    </div>
                  </div>

                  <div className="flex flex-col items-center">
                    <div className="h-8 flex items-end justify-center mb-1 print:h-8">
                      <svg className="w-28 h-7 text-black print:w-28 print:h-7" viewBox="0 0 120 30" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round">
                        <path d="M10 24 C 20 8, 30 5, 40 18 C 50 28, 65 8, 80 16 C 90 22, 100 10, 115 14" />
                      </svg>
                    </div>
                    <div className="border-t border-black pt-1 w-44 text-center">
                      <p className="font-bold">Headmaster</p>
                      <p className="text-[9.5px] text-gray-700 font-semibold truncate max-w-[180px] leading-none print:text-[9.5px]">{schoolName}</p>
                    </div>
                  </div>
                </div>

                {/* Verification Audit */}
                <div className="border-t border-gray-300 pt-1.5 flex flex-col sm:flex-row justify-between text-[9px] print:text-[9px] font-mono text-gray-600 gap-0.5 leading-tight">
                  <div>
                    <span>Examination Session: <strong className="text-black font-sans">{sessionYear}</strong></span>
                    <span className="mx-2">•</span>
                    <span>Result Declared: <strong className="text-black font-sans">{new Date().toLocaleDateString()}</strong></span>
                  </div>
                  <div className="sm:text-right">
                    <span>DMC #{studentResult?.id ? `DMC-${studentResult.id}` : 'DMC-PREVIEW'} • Total Prints: {printCount}</span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

      </div>
    </div>
  );
}
