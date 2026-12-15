import React, { useEffect, useState } from "react";
import { ChevronLeft, ChevronRight, X } from "lucide-react";

export const MEDIA_PRESETS = {
    portrait: { aspectRatio: "3 / 4", fit: "cover", focalPoint: "center 18%" },
    avatar: { aspectRatio: "1 / 1", fit: "cover", focalPoint: "center 18%" },
    card: { aspectRatio: "16 / 10", fit: "cover", focalPoint: "center center" },
    poster: { aspectRatio: "4 / 5", fit: "cover", focalPoint: "center center" },
    product: { aspectRatio: "1 / 1", fit: "contain", focalPoint: "center center" },
    banner: { aspectRatio: "16 / 9", fit: "cover", focalPoint: "center center" },
    logo: { aspectRatio: "16 / 9", fit: "contain", focalPoint: "center center" },
};

export function getInitials(nama = "", fallback = "HM") {
    const parts = String(nama || "").trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return fallback;
    return parts.slice(0, 2).map((w) => w[0]).join("").toUpperCase();
}

export function MediaImage({
    src,
    alt,
    label = "HIMASTI IT Del",
    preset,
    ratio,
    fit,
    focalPoint,
    eager = false,
    fallback = null,
    height,
    style = {},
    className = "",
    onClick,
}) {
    const presetConfig = preset ? MEDIA_PRESETS[preset] : null;
    const resolvedRatio = ratio || presetConfig?.aspectRatio || null;
    const resolvedFit = fit || presetConfig?.fit || "cover";
    const resolvedPos = focalPoint || presetConfig?.focalPoint || "center center";

    const [loaded, setLoaded] = useState(false);
    const [errored, setErrored] = useState(false);

    useEffect(() => {
        setLoaded(false);
        setErrored(false);
    }, [src]);

    const showImage = Boolean(src) && !errored;
    const boxStyle = {
        cursor: onClick ? "pointer" : "default",
        ...(resolvedRatio
            ? { aspectRatio: resolvedRatio }
            : height !== undefined
            ? { height: typeof height === "number" ? `${height}px` : height }
            : { aspectRatio: "16 / 10" }),
        ...style,
    };

    const isCompact = typeof height === "number" && height <= 90;

    return (
        <div
            className={`media-box ${resolvedFit === "contain" ? "media-box-contain" : ""} ${className}`}
            style={boxStyle}
            onClick={onClick}
        >
            {showImage ? (
                <>
                    {!loaded && <div className="media-skeleton" aria-hidden="true" />}
                    <img
                        src={src}
                        alt={alt || label || "Gambar HIMASTI IT Del"}
                        loading={eager ? "eager" : "lazy"}
                        decoding="async"
                        draggable="false"
                        onLoad={() => setLoaded(true)}
                        onError={() => setErrored(true)}
                        style={{
                            objectFit: resolvedFit,
                            objectPosition: resolvedPos,
                            opacity: loaded ? 1 : 0,
                        }}
                    />
                </>
            ) : fallback ? (
                fallback
            ) : (
                <div className={`media-placeholder ${isCompact ? "media-placeholder-compact" : ""}`}>
                    <img src="/img/himasti-logo-light.png" alt="Logo HIMASTI IT Del" draggable="false" />
                    {!isCompact && label && <span>{label}</span>}
                </div>
            )}
        </div>
    );
}

export function PortraitCard({
    src,
    name,
    role,
    themeClass = "figma-bph-theme-0",
    focalPoint = "center 18%",
    eager = false,
}) {
    const [loaded, setLoaded] = useState(false);
    const [errored, setErrored] = useState(false);

    useEffect(() => {
        setLoaded(false);
        setErrored(false);
    }, [src]);

    const showPhoto = Boolean(src) && !errored;

    return (
        <div className={`figma-bph-card ${themeClass}`}>
            {showPhoto ? (
                <>
                    {!loaded && <div className="media-skeleton media-skeleton-dark" aria-hidden="true" />}
                    <img
                        src={src}
                        alt={name ? `${name}${role ? ` — ${role}` : ""}` : "Pengurus HIMASTI IT Del"}
                        className="figma-bph-photo"
                        loading={eager ? "eager" : "lazy"}
                        decoding="async"
                        draggable="false"
                        onLoad={() => setLoaded(true)}
                        onError={() => setErrored(true)}
                        style={{
                            objectPosition: focalPoint,
                            opacity: loaded ? 1 : 0,
                        }}
                    />
                    <div className="figma-bph-scrim" aria-hidden="true" />
                </>
            ) : (
                <div className="figma-bph-silhouette" aria-hidden="true">
                    <svg viewBox="0 0 180 200" fill="#FFFFFF">
                        <circle cx="90" cy="60" r="38" />
                        <path d="M22,188 C22,138 50,110 90,110 C130,110 158,138 158,188 Z" />
                    </svg>
                </div>
            )}

            <div className="figma-bph-info">
                <strong className="figma-bph-name">{name}</strong>
                {role && <span className="figma-bph-role">{role}</span>}
            </div>
        </div>
    );
}

export function AvatarMedia({
    src,
    name = "",
    fallbackInitials,
    className = "",
    focalPoint = "center 18%",
    size,
    style = {},
    eager = false,
}) {
    const [loaded, setLoaded] = useState(false);
    const [errored, setErrored] = useState(false);

    useEffect(() => {
        setLoaded(false);
        setErrored(false);
    }, [src]);

    const showImg = Boolean(src) && !errored;
    const initials = fallbackInitials || getInitials(name, "HM");
    const sizeStyle = size ? { width: `${size}px`, height: `${size}px`, ...style } : style;

    return (
        <div className={`media-avatar ${className}`} style={sizeStyle}>
            {showImg ? (
                <>
                    {!loaded && <div className="media-skeleton" aria-hidden="true" />}
                    <img
                        src={src}
                        alt={name || "Foto profil anggota"}
                        loading={eager ? "eager" : "lazy"}
                        decoding="async"
                        draggable="false"
                        onLoad={() => setLoaded(true)}
                        onError={() => setErrored(true)}
                        style={{
                            objectFit: "cover",
                            objectPosition: focalPoint,
                            opacity: loaded ? 1 : 0,
                        }}
                    />
                </>
            ) : (
                <span className="media-avatar-initials" aria-hidden="true">
                    {initials}
                </span>
            )}
        </div>
    );
}

export function Lightbox({ photos, index, onClose, onNavigate }) {
    useEffect(() => {
        if (index === null || index === undefined) return;
        const onKey = (e) => {
            if (e.key === "Escape") onClose();
            if (e.key === "ArrowLeft") onNavigate((index - 1 + photos.length) % photos.length);
            if (e.key === "ArrowRight") onNavigate((index + 1) % photos.length);
        };
        window.addEventListener("keydown", onKey);
        return () => window.removeEventListener("keydown", onKey);
    }, [index, photos, onClose, onNavigate]);

    if (index === null || index === undefined || !photos[index]) return null;
    const current = photos[index];

    return (
        <div className="lightbox-backdrop" onClick={onClose} role="dialog" aria-modal="true" aria-label="Pratinjau Foto Galeri">
            <div className="lightbox-card" onClick={(e) => e.stopPropagation()}>
                <div className="row-between" style={{ width: "100%", color: "#FFFFFF" }}>
                    <span style={{ fontWeight: 700, fontSize: "15px" }}>
                        Foto {index + 1} dari {photos.length}
                    </span>
                    <button type="button" className="btn btn-hero-outline btn-sm" onClick={onClose} aria-label="Tutup">
                        <X size={18} /> Tutup
                    </button>
                </div>

                <img src={current.image_url} alt={current.keterangan || "Foto kegiatan"} />

                <div className="row-between" style={{ width: "100%", color: "#CFE0F5" }}>
                    <span style={{ fontSize: "15px" }}>{current.keterangan || "Dokumentasi kegiatan HIMASTI IT Del"}</span>
                    {photos.length > 1 && (
                        <div className="row">
                            <button
                                type="button"
                                className="btn btn-hero-outline btn-sm"
                                onClick={() => onNavigate((index - 1 + photos.length) % photos.length)}
                            >
                                <ChevronLeft size={18} /> Sebelumnya
                            </button>
                            <button
                                type="button"
                                className="btn btn-hero-outline btn-sm"
                                onClick={() => onNavigate((index + 1) % photos.length)}
                            >
                                Berikutnya <ChevronRight size={18} />
                            </button>
                        </div>
                    )}
                </div>
            </div>
        </div>
    );
}
