import React, { useEffect, useRef, useState } from "react";
import { Link } from "@inertiajs/react";
import { ChevronLeft, ChevronRight } from "lucide-react";

/* Figma Subpage Banner: Light Pale Blue (#EAF1FB) + Right Double-Layered Navy Wave */
export function PageBanner({ eyebrow, title, subtitle, backHref, backLabel, actions }) {
    return (
        <section className="page-banner">
            <div className="page-banner-wave" aria-hidden="true">
                <svg viewBox="0 0 520 220" preserveAspectRatio="none">
                    <defs>
                        <linearGradient id="subWaveNavy" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0%" stopColor="#3B67A8" />
                            <stop offset="55%" stopColor="#1E3B76" />
                            <stop offset="100%" stopColor="#0F1B4C" />
                        </linearGradient>
                    </defs>
                    <path d="M135,0 C75,65 165,145 75,220 L520,220 L520,0 Z" fill="#CFE0F5" opacity="0.9" />
                    <path d="M210,0 C145,70 235,148 155,220 L520,220 L520,0 Z" fill="url(#subWaveNavy)" />
                </svg>
            </div>

            <div className="container page-banner-inner">
                <div className="row-between" style={{ alignItems: "flex-end", gap: "18px" }}>
                    <div style={{ maxWidth: "740px" }}>
                        <div className="page-banner-crumb">
                            {backHref ? (
                                <Link href={backHref}>&larr; {backLabel || "Kembali"}</Link>
                            ) : (
                                <>
                                    <Link href="/">Beranda</Link>
                                    <span>/</span>
                                    <span>{eyebrow || title}</span>
                                </>
                            )}
                        </div>
                        <h1>{title}</h1>
                        {subtitle && <p>{subtitle}</p>}
                    </div>
                    {actions && <div className="row">{actions}</div>}
                </div>
            </div>
        </section>
    );
}

/* Horizontal Swipeable Carousel (Touch Swipe + Mouse Drag + Tombol Panah Bulat < >) */
export function SwipeCarousel({ title, subtitle, moreHref, moreLabel, showArrows = true, children, ariaLabel = "Karusel Geser" }) {
    const trackRef = useRef(null);
    const dragState = useRef({ active: false, startX: 0, scrollLeft: 0, moved: false });
    const [dragging, setDragging] = useState(false);
    const [canPrev, setCanPrev] = useState(false);
    const [canNext, setCanNext] = useState(true);

    const updateEdges = () => {
        const el = trackRef.current;
        if (!el) return;
        setCanPrev(el.scrollLeft > 8);
        setCanNext(el.scrollLeft + el.clientWidth < el.scrollWidth - 8);
    };

    useEffect(() => {
        updateEdges();
        const onResize = () => updateEdges();
        window.addEventListener("resize", onResize);
        return () => window.removeEventListener("resize", onResize);
    }, [children]);

    const slideBy = (dir) => {
        const el = trackRef.current;
        if (!el) return;
        const step = Math.max(300, Math.round(el.clientWidth * 0.78));
        el.scrollBy({ left: dir * step, behavior: "smooth" });
    };

    const onMouseDown = (e) => {
        const el = trackRef.current;
        if (!el) return;
        dragState.current = { active: true, startX: e.pageX - el.offsetLeft, scrollLeft: el.scrollLeft, moved: false };
        setDragging(true);
    };

    const onMouseMove = (e) => {
        if (!dragState.current.active) return;
        const el = trackRef.current;
        if (!el) return;
        const x = e.pageX - el.offsetLeft;
        const walk = x - dragState.current.startX;
        if (Math.abs(walk) > 6) {
            dragState.current.moved = true;
            e.preventDefault();
            el.scrollLeft = dragState.current.scrollLeft - walk * 1.15;
        }
    };

    const stopDrag = () => {
        dragState.current.active = false;
        setDragging(false);
    };

    const onClickCapture = (e) => {
        if (dragState.current.moved) {
            e.preventDefault();
            e.stopPropagation();
            dragState.current.moved = false;
        }
    };

    return (
        <div>
            <div className="section-head">
                <div>
                    <h2>{title}</h2>
                    {subtitle && <p>{subtitle}</p>}
                </div>
                <div className="row" style={{ gap: "12px" }}>
                    {moreHref && (
                        <Link href={moreHref} className="figma-inline-link">
                            {moreLabel || "Lihat Semua"} &rarr;
                        </Link>
                    )}
                    {showArrows && (
                        <div className="carousel-controls" aria-label={`Navigasi ${ariaLabel}`}>
                            <button
                                type="button"
                                className="carousel-arrow"
                                onClick={() => slideBy(-1)}
                                disabled={!canPrev}
                                aria-label="Geser ke kiri"
                                title="Geser ke kiri"
                            >
                                <ChevronLeft size={20} />
                            </button>
                            <button
                                type="button"
                                className="carousel-arrow"
                                onClick={() => slideBy(1)}
                                disabled={!canNext}
                                aria-label="Geser ke kanan"
                                title="Geser ke kanan"
                            >
                                <ChevronRight size={20} />
                            </button>
                        </div>
                    )}
                </div>
            </div>

            <div
                ref={trackRef}
                className={`swipe-track ${dragging ? "dragging" : ""}`}
                onScroll={updateEdges}
                onMouseDown={onMouseDown}
                onMouseMove={onMouseMove}
                onMouseUp={stopDrag}
                onMouseLeave={stopDrag}
                onClickCapture={onClickCapture}
                role="region"
                aria-label={ariaLabel}
            >
                {children}
            </div>
        </div>
    );
}
