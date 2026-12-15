import React from "react";
import { Head, Link, useForm } from "@inertiajs/react";
import { ArrowLeft, ShieldCheck } from "lucide-react";
import { FlashAlert } from "../../../himasti/components/SharedUI";

export default function SdiTotp({ identifier = "", qrCode = null }) {
    const form = useForm({ code: "" });

    const submit = (e) => {
        e.preventDefault();
        form.post("/login/sdi-totp");
    };

    return (
        <>
            <Head title="Verifikasi TOTP — HIMASTI IT Del" />
            <div className="figma-login-shell">
                <section className="figma-login-left">
                    <Link href="/" className="figma-login-brand">
                        <span>HIMASTI</span>
                    </Link>

                    <div className="figma-login-hero">
                        <h1>
                            Verifikasi
                            <br />
                            Dua Langkah.
                        </h1>
                        <p>
                            Masukkan kode 6 digit dari aplikasi autentikator Anda untuk menyelesaikan proses masuk ke portal anggota.
                        </p>
                    </div>

                    <div aria-hidden="true" />
                </section>

                <section className="figma-login-right">
                    <div className="figma-login-right-wrap">
                        <Link href="/login?tab=anggota" className="adm-back-btn figma-login-back">
                            <ArrowLeft size={14} /> Kembali
                        </Link>
                        <div className="figma-login-card">
                            <h2>Verifikasi TOTP</h2>
                            <div className="figma-login-sub">
                                {identifier ? (
                                    <>
                                        Akun SDI: <strong>{identifier}</strong>
                                    </>
                                ) : (
                                    "Selesaikan verifikasi dua langkah untuk melanjutkan."
                                )}
                            </div>

                            <FlashAlert />

                            {qrCode && (
                                <div style={{ textAlign: "center", margin: "0 0 18px" }}>
                                    <p style={{ fontSize: "13px", lineHeight: 1.5, color: "#334155", marginBottom: "10px" }}>
                                        Pindai kode QR berikut dengan aplikasi autentikator Anda, lalu masukkan kode 6 digit yang muncul.
                                    </p>
                                    <img
                                        src={qrCode}
                                        alt="QR Code TOTP"
                                        style={{ width: "100%", maxWidth: "200px", margin: "0 auto", display: "block" }}
                                    />
                                </div>
                            )}

                            <form onSubmit={submit} className="stack" style={{ gap: "16px" }}>
                                <div className="figma-login-field">
                                    <label htmlFor="sdi_totp_code">Kode Verifikasi</label>
                                    <input
                                        id="sdi_totp_code"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="one-time-code"
                                        maxLength={6}
                                        required
                                        autoFocus
                                        className="figma-login-input"
                                        placeholder="000000"
                                        value={form.data.code}
                                        onChange={(e) =>
                                            form.setData("code", e.target.value.replace(/\D/g, "").slice(0, 6))
                                        }
                                    />
                                    {form.errors.code && (
                                        <div style={{ color: "#B91C1C", fontSize: "12.5px", marginTop: "6px" }}>
                                            {form.errors.code}
                                        </div>
                                    )}
                                </div>

                                <button
                                    type="submit"
                                    className="figma-login-submit"
                                    disabled={form.processing}
                                >
                                    {form.processing ? "Memverifikasi..." : "Verifikasi"}
                                </button>

                                <div
                                    className="row"
                                    style={{
                                        gap: "8px",
                                        alignItems: "flex-start",
                                        fontSize: "12.5px",
                                        color: "#475569",
                                        background: "#F1F5F9",
                                        padding: "10px 12px",
                                        borderRadius: "8px",
                                    }}
                                >
                                    <ShieldCheck size={16} style={{ flexShrink: 0, marginTop: "1px" }} />
                                    <span>
                                        Buka aplikasi autentikator (Google Authenticator, Microsoft Authenticator, atau sejenisnya)
                                        untuk melihat kode terbaru.
                                    </span>
                                </div>
                            </form>
                        </div>
                    </div>
                </section>
            </div>
        </>
    );
}
