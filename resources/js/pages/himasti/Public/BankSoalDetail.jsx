import React from "react";
import { Link, usePage } from "@inertiajs/react";
import { ArrowLeft, FileText } from "lucide-react";
import PublicLayout from "../../../himasti/layouts/PublicLayout";

export default function BankSoalDetail({ course }) {
    const { currentAnggota } = usePage().props;
    const files = course?.files || [];

    return (
        <PublicLayout title={`${course?.mata_kuliah || "Bank Soal"} — Pusat Akademik`}>
            <section className="figma-tentang-banner" style={{ paddingTop: "22px", paddingBottom: "48px" }}>
                <div className="figma-tentang-wave-right" aria-hidden="true">
                    <svg viewBox="0 0 640 280" preserveAspectRatio="none">
                        <defs>
                            <linearGradient id="bsDetWaveNavy" x1="0" y1="0" x2="1" y2="1">
                                <stop offset="0%" stopColor="#6D95CE" />
                                <stop offset="50%" stopColor="#355F9F" />
                                <stop offset="100%" stopColor="#162D68" />
                            </linearGradient>
                        </defs>
                        <path
                            d="M158,0 C74,44 68,108 118,160 C158,200 94,242 108,280 L640,280 L640,0 Z"
                            fill="#CFE0F5"
                            opacity="0.95"
                        />
                        <path
                            d="M212,0 C130,44 124,110 174,162 C214,202 152,244 166,280 L640,280 L640,0 Z"
                            fill="url(#bsDetWaveNavy)"
                        />
                    </svg>
                </div>

                <div className="container figma-tentang-banner-inner">
                    <div className="page-banner-crumb" style={{ marginBottom: "10px" }}>
                        <Link href="/">Beranda</Link>
                        <span>/</span>
                        <Link href="/akademik">Pusat Akademik</Link>
                        <span>/</span>
                        <span>{course?.mata_kuliah}</span>
                    </div>

                    <h1>{course?.mata_kuliah}</h1>
                    <p>
                        Semester {course?.semester} &middot; {course?.jumlah_file ?? files.length} berkas tersedia.
                        Login sebagai anggota S1 Informatika untuk mengunduh berkas resmi terverifikasi.
                    </p>
                </div>

                <svg className="figma-event-banner-wave-bot" viewBox="0 0 1440 28" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0,12 C280,0 560,26 920,14 C1180,5 1340,18 1440,10 L1440,28 L0,28 Z" fill="#FAFBFD" />
                </svg>
            </section>

            <div style={{ background: "#FAFBFD" }}>
                <section className="section" style={{ paddingTop: "28px", paddingBottom: "72px" }}>
                    <div className="container stack" style={{ gap: "18px", maxWidth: "900px" }}>
                        <div>
                            <Link href="/akademik" className="adm-back-btn" style={{ textDecoration: "none", display: "inline-flex" }}>
                                <ArrowLeft size={14} /> Kembali ke Bank Soal &amp; Materi
                            </Link>
                        </div>

                        <div className="figma-bs-detail-card">
                            <div className="figma-bs-detail-head">
                                <div>
                                    <h2>{course?.mata_kuliah}</h2>
                                    <div className="figma-bs-detail-meta">
                                        <div>Semester {course?.semester}</div>
                                        <div>Urutan berkas: UTS &rarr; UAS &rarr; Kuis &rarr; Proyek &rarr; Materi mingguan</div>
                                    </div>
                                </div>

                                <Link href="/akademik" className="figma-bs-back-link">
                                    &larr; Daftar Mata Kuliah
                                </Link>
                            </div>

                            {files.length === 0 ? (
                                <div className="empty">Belum ada berkas untuk mata kuliah ini.</div>
                            ) : (
                                <div className="figma-bs-file-list" role="table" aria-label={`Daftar berkas ${course?.mata_kuliah}`}>
                                    {files.map((item) => {
                                        const actionHref = currentAnggota
                                            ? item.portal_url
                                            : `/login?tab=anggota&redirect=${encodeURIComponent(item.portal_url)}`;

                                        return (
                                            <div key={item.id} className="figma-bs-file-row" role="row">
                                                <div className="figma-bs-file-kind" role="cell">
                                                    {item.jenis_label}
                                                </div>
                                                <div className="figma-bs-file-name" role="cell">
                                                    <FileText size={15} style={{ color: "#64748B", flexShrink: 0 }} aria-hidden="true" />
                                                    <span>{item.nama_berkas}</span>
                                                </div>
                                                <div className="figma-bs-file-action" role="cell">
                                                    <Link href={actionHref} className="figma-pemira-link">
                                                        {currentAnggota ? "Buka & unduh \u2192" : "Masuk untuk unduh"}
                                                    </Link>
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </div>
                </section>
            </div>
        </PublicLayout>
    );
}
