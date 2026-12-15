import React from "react";
import { Link, usePage } from "@inertiajs/react";
import { AlertTriangle } from "lucide-react";

export function FlashAlert() {
    const { flash, errors } = usePage().props;
    const errorList = errors ? Object.values(errors) : [];

    return (
        <>
            {flash?.success && (
                <div className="alert alert-ok" role="status">
                    {flash.success}
                </div>
            )}
            {flash?.error && (
                <div className="alert alert-err" role="alert">
                    {flash.error}
                </div>
            )}
            {errorList.length > 0 && (
                <div className="alert alert-err" role="alert">
                    <strong>Periksa kembali isian formulir Anda:</strong>
                    <ul style={{ margin: "6px 0 0 18px" }}>
                        {errorList.map((msg, i) => (
                            <li key={i}>{msg}</li>
                        ))}
                    </ul>
                </div>
            )}
        </>
    );
}

export function Pagination({ meta }) {
    if (!meta || meta.last_page <= 1) return null;
    return (
        <div className="row-between" style={{ marginTop: "22px" }}>
            <span className="muted text-sm">
                Halaman <strong>{meta.current_page}</strong> dari <strong>{meta.last_page}</strong> ({meta.total} data)
            </span>
            <div className="row">
                {meta.prev_page_url ? (
                    <Link href={meta.prev_page_url} className="btn btn-outline btn-sm" preserveScroll>
                        &larr; Sebelumnya
                    </Link>
                ) : (
                    <button type="button" className="btn btn-outline btn-sm" disabled>
                        &larr; Sebelumnya
                    </button>
                )}
                {meta.next_page_url ? (
                    <Link href={meta.next_page_url} className="btn btn-outline btn-sm" preserveScroll>
                        Berikutnya &rarr;
                    </Link>
                ) : (
                    <button type="button" className="btn btn-outline btn-sm" disabled>
                        Berikutnya &rarr;
                    </button>
                )}
            </div>
        </div>
    );
}

export function LpjAlert({ items }) {
    if (!items || items.length === 0) return null;
    return (
        <section className="lpj-alert" role="alert" aria-label="Peringatan LPJ Belum Diunggah">
            <div className="lpj-alert-header">
                <div className="lpj-alert-icon" aria-hidden="true">
                    <AlertTriangle size={22} />
                </div>
                <div>
                    <h2 style={{ fontSize: "20px", color: "#92400E" }}>Peringatan: LPJ Belum Diunggah</h2>
                    <p style={{ fontSize: "15px", color: "#92400E", marginTop: "3px" }}>
                        Terdapat {items.length} kegiatan yang melewati batas 14 hari sejak selesai namun belum melengkapi dokumen LPJ.
                    </p>
                </div>
            </div>

            <div className="lpj-alert-list">
                {items.map((lp) => (
                    <div key={lp.id} className="lpj-alert-item">
                        <div>
                            <strong style={{ color: "var(--ink)", fontSize: "16px" }}>{lp.nama}</strong>
                            <div className="muted" style={{ fontSize: "14px", marginTop: "4px" }}>
                                {lp.divisi_nama} &middot; Selesai {lp.tanggal_selesai}{" "}
                                <span className="badge badge-danger" style={{ marginLeft: "6px" }}>
                                    Terlambat {lp.hari_terlambat} hari
                                </span>
                            </div>
                        </div>
                        <Link href={`/admin/proker#proker-${lp.id}`} className="btn btn-primary btn-sm">
                            Unggah LPJ
                        </Link>
                    </div>
                ))}
            </div>
        </section>
    );
}
