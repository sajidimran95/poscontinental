@extends('store.layouts.auth')
@section('title', 'Wholesale Login')
@section('inline_flash', '1')

@php
    $store = $shop['name'];
    $authLogoUrl = $shop['logo_url'];
    $landingCats = collect($nav_categories ?? [])->take(8);
    $loginError = $errors->first('login') ?: $errors->first('password') ?: $errors->first() ?: session('error');
@endphp

@push('head')
<style>
    .wl { --navy:#0a1a33; --navy2:#13294b; --navy3:#1d3f75; --red:#c8102e; --gold:#c99a2e; --gold2:#e8c46a; --ink:#0f1b2d; --muted:#5d6779; --line:#e6e2d8; --bg:#f6f5f1; }
    .wl { background: var(--bg); color: var(--ink); }
    .wl .serif { font-family: Fraunces, Georgia, serif; letter-spacing: -.015em; }
    .wl svg.i { width: 20px; height: 20px; stroke: currentColor; fill: none; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; flex: none; }
    .wl-ann { background: #06122a; color: #b8c3d8; font-size: 13px; }
    .wl-hero { position: relative; overflow: hidden; color: #fff; background: var(--navy); }
    .wl-hero::before { content: ""; position: absolute; inset: 0; pointer-events: none; background:
        radial-gradient(900px 500px at 90% 0%, rgba(29,63,117,.9), transparent 60%),
        radial-gradient(600px 400px at 0% 100%, rgba(200,16,46,.22), transparent 60%); }
    .wl-hero::after { content: ""; position: absolute; inset: 0; pointer-events: none;
        background-image: linear-gradient(rgba(255,255,255,.04) 1px, transparent 1px), linear-gradient(90deg, rgba(255,255,255,.04) 1px, transparent 1px);
        background-size: 56px 56px; -webkit-mask-image: radial-gradient(ellipse at 30% 40%, #000 20%, transparent 75%); mask-image: radial-gradient(ellipse at 30% 40%, #000 20%, transparent 75%); }
    .wl-hero > * { position: relative; z-index: 1; }
    .wl-mark { width: 44px; height: 44px; border-radius: 12px; background: linear-gradient(145deg, #e0213f, #7c0c1f); display: grid; place-items: center; font-weight: 800; font-size: 18px;
        box-shadow: inset 0 1px 0 rgba(255,255,255,.25), 0 6px 16px -4px rgba(200,16,46,.6); }
    .wl-pill { display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 800; letter-spacing: .1em; text-transform: uppercase; padding: 7px 14px; border-radius: 999px;
        background: rgba(201,154,46,.14); color: var(--gold2); border: 1px solid rgba(232,196,106,.25); }
    .wl-h1 { font-size: clamp(36px, 5vw, 62px); line-height: 1.05; font-weight: 600; }
    .wl-h1 em { font-style: italic; background: linear-gradient(90deg, var(--gold2), var(--gold)); -webkit-background-clip: text; background-clip: text; color: transparent; }
    .wl-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border: 0; cursor: pointer; font-weight: 700; font-size: 15px; padding: 14px 24px; border-radius: 12px; transition: .2s; }
    .wl-btn-red { background: linear-gradient(180deg, #e0213f, var(--red)); color: #fff; box-shadow: 0 8px 20px -6px rgba(200,16,46,.55), inset 0 1px 0 rgba(255,255,255,.2); }
    .wl-btn-red:hover { transform: translateY(-1px); }
    .wl-btn-line { background: transparent; color: #fff; border: 1.5px solid rgba(255,255,255,.25); }
    .wl-btn-line:hover { background: rgba(255,255,255,.08); }
    .wl-card { background: #fff; color: var(--ink); border-radius: 22px; padding: 36px; box-shadow: 0 30px 70px -20px rgba(0,0,0,.45); position: relative; }
    .wl-card::before { content: ""; position: absolute; inset: -1px; border-radius: 23px; padding: 1px; pointer-events: none;
        background: linear-gradient(160deg, rgba(232,196,106,.75), transparent 40%);
        -webkit-mask: linear-gradient(#000 0 0) content-box, linear-gradient(#000 0 0); -webkit-mask-composite: xor; mask-composite: exclude; }
    .wl-inp { display: flex; align-items: center; gap: 10px; border: 1.5px solid #e3e6ec; border-radius: 12px; padding: 0 14px; background: #fbfbfa; transition: .2s; }
    .wl-inp:focus-within { border-color: var(--navy2); background: #fff; box-shadow: 0 0 0 4px rgba(19,41,75,.08); }
    .wl-inp svg.i { width: 18px; height: 18px; color: #98a1b2; }
    .wl-inp input { flex: 1; border: 0; background: transparent; padding: 14px 0; font-size: 15px; font-weight: 500; outline: none; min-width: 0; }
    .wl-flag { height: 5px; background: linear-gradient(90deg, var(--red) 0 33.3%, #fff 33.3% 66.6%, var(--navy3) 66.6%); }
    .wl-eyebrow { display: inline-flex; align-items: center; gap: 10px; color: var(--red); font-weight: 800; font-size: 12px; letter-spacing: .14em; text-transform: uppercase; }
    .wl-eyebrow::before { content: ""; width: 22px; height: 2px; background: currentColor; }
    .wl-h2 { font-size: clamp(30px, 3.6vw, 44px); line-height: 1.1; font-weight: 600; }
    .wl-feat { background: #fff; border: 1px solid var(--line); border-radius: 20px; padding: 28px; transition: .3s; position: relative; overflow: hidden; }
    .wl-feat::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 3px; background: linear-gradient(90deg, var(--red), var(--gold)); transform: scaleX(0); transform-origin: left; transition: .4s; }
    .wl-feat:hover { transform: translateY(-6px); box-shadow: 0 18px 40px -16px rgba(10,26,51,.2); }
    .wl-feat:hover::after { transform: scaleX(1); }
    .wl-feat .ic { width: 54px; height: 54px; border-radius: 15px; display: grid; place-items: center; margin-bottom: 20px; background: linear-gradient(145deg, var(--navy2), var(--navy)); color: var(--gold2); }
    .wl-feat .ic svg.i { width: 24px; height: 24px; }
    .wl-step { background: #fff; border-radius: 20px; padding: 32px; position: relative; }
    .wl-step .n { position: absolute; top: 16px; right: 24px; font: 600 54px/1 Fraunces, Georgia, serif; color: #efebe1; }
    .wl-step .ic { width: 46px; height: 46px; border-radius: 50%; background: var(--red); color: #fff; display: grid; place-items: center; margin-bottom: 18px; }
    .wl-ck { flex: none; width: 30px; height: 30px; border-radius: 50%; background: rgba(200,16,46,.1); color: var(--red); display: grid; place-items: center; }
    .wl-ck svg.i { width: 16px; height: 16px; stroke-width: 2.6; }
    .wl-panel { background: linear-gradient(155deg, var(--navy2), var(--navy)); border-radius: 26px; padding: 36px; color: #fff; position: relative; overflow: hidden; box-shadow: 0 30px 70px -24px rgba(10,26,51,.5); }
    .wl-panel::before { content: ""; position: absolute; right: -100px; top: -100px; width: 300px; height: 300px; border-radius: 50%; background: radial-gradient(circle, rgba(201,154,46,.35), transparent 70%); }
    .wl-panel .box { background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.1); border-radius: 16px; padding: 20px; position: relative; }
    .wl-cat { border-radius: 18px; padding: 22px; color: #fff; min-height: 120px; display: flex; flex-direction: column; justify-content: space-between; position: relative; overflow: hidden; }
    .wl-cat::after { content: ""; position: absolute; right: -30px; bottom: -30px; width: 110px; height: 110px; border-radius: 50%; background: rgba(255,255,255,.08); }
    .wl-cta { background: linear-gradient(120deg, var(--red), #7c0c1f); color: #fff; border-radius: 26px; padding: 44px; }
    @media (max-width: 640px) { .wl-card { padding: 26px 20px; } .wl-cta, .wl-panel { padding: 28px; } }

    /* Split hero */
    .wl-split { display: grid; grid-template-columns: 1.25fr 1fr; min-height: 100vh; }
    .wl-photo { position: relative; overflow: hidden; background: var(--navy); color: #fff; }
    .wl-photo__img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0; transition: opacity 1.4s ease; transform-origin: 60% 40%; }
    .wl-photo__img.is-on { opacity: 1; animation: wlKen 10s ease-out forwards; }
    @keyframes wlKen { from { transform: scale(1.03); } to { transform: scale(1.16) translate(-2%, -1%); } }
    .wl-photo__shade { position: absolute; inset: 0; background: linear-gradient(180deg, rgba(10,26,51,.55) 0%, rgba(10,26,51,.2) 35%, rgba(10,26,51,.92) 100%), linear-gradient(90deg, rgba(10,26,51,.6), transparent 70%); }
    .wl-photo__inner { position: relative; z-index: 2; height: 100%; min-height: 100vh; display: flex; flex-direction: column; padding: 34px 48px 44px; }
    .wl-tag { display: inline-flex; align-items: center; gap: 8px; padding: 9px 14px; border-radius: 999px; font-size: 13px; font-weight: 700; background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.2); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px); }
    .wl-tag svg.i { width: 16px; height: 16px; color: var(--gold2); }
    .wl-photo__dots { display: flex; gap: 8px; }
    .wl-photo__dots i { width: 30px; height: 4px; border-radius: 4px; background: rgba(255,255,255,.3); transition: background .4s, width .4s; }
    .wl-photo__dots i.is-on { width: 54px; background: var(--gold2); }
    .wl-side { position: relative; display: flex; flex-direction: column; padding: 30px 48px; background: radial-gradient(500px 300px at 100% 0%, rgba(201,154,46,.14), transparent 60%), var(--bg); }
    .wl-side::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 5px; background: linear-gradient(180deg, var(--red) 0 33.3%, #fff 33.3% 66.6%, var(--navy3) 66.6%); }
    .wl-side .wl-card { box-shadow: 0 30px 60px -28px rgba(10,26,51,.35); }
    @media (max-width: 1023px) {
        .wl-split { grid-template-columns: 1fr; }
        .wl-photo__inner { min-height: 400px; padding: 22px 20px 26px; }
        .wl-side { padding: 28px 16px 36px; }
        .wl-side::before { display: none; }
    }

    /* Motion */
    @keyframes wlRise { from { opacity: 0; transform: translateY(28px); } to { opacity: 1; transform: none; } }
    @keyframes wlFloat { 0%,100% { transform: translateY(0) rotate(0); } 50% { transform: translateY(-10px) rotate(-1deg); } }
    @keyframes wlDrift { 0%,100% { transform: translate(0,0) scale(1); } 50% { transform: translate(-40px,30px) scale(1.1); } }
    @keyframes wlShine { 0% { transform: translateX(-120%) skewX(-20deg); } 60%,100% { transform: translateX(260%) skewX(-20deg); } }
    @keyframes wlMarquee { to { transform: translateX(-50%); } }
    @keyframes wlCardIn { from { opacity: 0; transform: translateY(40px) scale(.97); } to { opacity: 1; transform: none; } }
    @keyframes wlGlow { 0%,100% { opacity: .55; } 50% { opacity: 1; } }
    .wl-rise { opacity: 0; animation: wlRise .9s cubic-bezier(.2,.7,.2,1) forwards; animation-delay: var(--d, 0s); }
    .wl-card { animation: wlCardIn 1s cubic-bezier(.2,.8,.2,1) .25s both; }
    .wl-orb { position: absolute; border-radius: 50%; pointer-events: none; z-index: 0; filter: blur(6px); animation: wlDrift 16s ease-in-out infinite; }
    .wl-btn-red { position: relative; overflow: hidden; isolation: isolate; }
    .wl-btn-red::after { content: ""; position: absolute; top: 0; bottom: 0; left: 0; width: 40%; z-index: -1; background: linear-gradient(90deg, transparent, rgba(255,255,255,.35), transparent); animation: wlShine 3.6s ease-in-out infinite; }
    .wl-chip { position: absolute; z-index: 3; display: flex; align-items: center; gap: 10px; padding: 11px 15px; border-radius: 14px; font-size: 12.5px; color: #fff;
        background: #13294b; border: 1px solid rgba(255,255,255,.16); box-shadow: 0 20px 44px -18px rgba(0,0,0,.6); animation: wlFloat 6s ease-in-out infinite; }
    .wl-chip b { display: block; font-size: 14px; }
    .wl-chip span { color: #a9b6cf; }
    .wl-chip i { width: 34px; height: 34px; border-radius: 10px; display: grid; place-items: center; font-style: normal; }
    .wl-ticker { overflow: hidden; background: #fff; border-bottom: 1px solid var(--line); -webkit-mask-image: linear-gradient(90deg, transparent, #000 5%, #000 95%, transparent); mask-image: linear-gradient(90deg, transparent, #000 5%, #000 95%, transparent); }
    .wl-ticker__track { display: flex; width: max-content; animation: wlMarquee 40s linear infinite; }
    .wl-ticker__item { display: inline-flex; align-items: center; padding: 22px 0; white-space: nowrap; font: 600 21px Fraunces, Georgia, serif; color: #a7a294; }
    .wl-ticker__item::after { content: "★"; color: var(--gold); font-size: 13px; margin: 0 34px; }
    .wl-reveal { opacity: 0; transform: translateY(28px); transition: opacity .8s cubic-bezier(.2,.7,.2,1), transform .8s cubic-bezier(.2,.7,.2,1); transition-delay: var(--d, 0s); }
    .wl-reveal.is-in { opacity: 1; transform: none; }
    .wl-step .ic, .wl-feat .ic { transition: transform .35s cubic-bezier(.2,1.4,.5,1); }
    .wl-step:hover .ic, .wl-feat:hover .ic { transform: scale(1.12) rotate(-6deg); }
    .wl-step { transition: transform .3s ease, box-shadow .3s ease; }
    .wl-step:hover { transform: translateY(-6px); box-shadow: 0 18px 40px -18px rgba(10,26,51,.25); }
    .wl-cat { transition: transform .3s ease, box-shadow .3s ease; }
    .wl-cat:hover { transform: translateY(-6px) scale(1.02); box-shadow: 0 22px 40px -18px rgba(10,26,51,.5); }
    .wl-panel .box { transition: background .3s ease, transform .3s ease; }
    .wl-panel .box:hover { background: rgba(255,255,255,.12); transform: translateY(-3px); }
    .wl-glow { animation: wlGlow 4s ease-in-out infinite; }
    @media (max-width: 1023px) { .wl-chip { display: none; } }

    /* v5 login polish */
    .wl-side { overflow: hidden; isolation: isolate; }
    .wl-side__bg { position: absolute; inset: 0; z-index: -1; pointer-events: none; background-image: radial-gradient(rgba(19,41,75,.12) 1px, transparent 1.2px); background-size: 22px 22px; -webkit-mask-image: radial-gradient(ellipse at 50% 45%, #000 10%, transparent 70%); mask-image: radial-gradient(ellipse at 50% 45%, #000 10%, transparent 70%); }
    .wl-side .wl-orb { z-index: -1; filter: blur(40px); opacity: .55; }
    @property --wl-ang { syntax: '<angle>'; inherits: false; initial-value: 0deg; }
    .wl-side .wl-card::before { inset: -1.5px; padding: 1.5px; background: conic-gradient(from var(--wl-ang), rgba(232,196,106,.9), rgba(200,16,46,.15) 30%, rgba(19,41,75,.1) 55%, rgba(200,16,46,.6) 80%, rgba(232,196,106,.9)); animation: wlSpin 6s linear infinite; }
    .wl-wave { animation: wlWave 2.4s ease-in-out 1s 2; }
    @keyframes wlWave { 0%,60%,100% { transform: rotate(0); } 10%,30% { transform: rotate(14deg); } 20% { transform: rotate(-8deg); } 40% { transform: rotate(-4deg); } 50% { transform: rotate(10deg); } }
    @keyframes wlSpin { to { --wl-ang: 360deg; } }
    .wl-portal { display: inline-flex; align-items: center; gap: 8px; font-size: 11px; font-weight: 800; letter-spacing: .14em; text-transform: uppercase; color: #13294b; background: #eef2f8; border-radius: 999px; padding: 6px 12px 6px 10px; }
    .wl-portal i { width: 8px; height: 8px; border-radius: 50%; background: #16a34a; box-shadow: 0 0 0 0 rgba(22,163,74,.5); animation: wlPing 2s ease-out infinite; }
    @keyframes wlPing { 0% { box-shadow: 0 0 0 0 rgba(22,163,74,.5); } 80%, 100% { box-shadow: 0 0 0 8px rgba(22,163,74,0); } }
    .wl-eye { border: 0; background: transparent; color: #98a1b2; padding: 6px; margin-right: -6px; border-radius: 8px; cursor: pointer; display: grid; place-items: center; }
    .wl-eye:hover { color: #13294b; background: #f1f3f7; }
    .wl-btn-red.is-loading { pointer-events: none; opacity: .9; }
    .wl-btn-red .wl-spin { display: none; width: 18px; height: 18px; border-radius: 50%; border: 2.5px solid rgba(255,255,255,.35); border-top-color: #fff; animation: wlRot .7s linear infinite; }
    .wl-btn-red.is-loading .wl-spin { display: inline-block; }
    .wl-btn-red.is-loading svg.i { display: none; }
    @keyframes wlRot { to { transform: rotate(360deg); } }
    .wl-trust { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 10px; margin-top: 18px; }
    .wl-trust div { display: flex; flex-direction: column; align-items: center; text-align: center; gap: 6px; font-size: 11.5px; font-weight: 700; color: #5d6779; padding: 12px 6px; border-radius: 14px; background: rgba(255,255,255,.7); border: 1px solid #ebe7dd; backdrop-filter: blur(6px); }
    .wl-trust div svg.i { width: 20px; height: 20px; color: #c8102e; }
    .wl-req { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; text-align: center; gap: 4px 8px; margin-top: 14px; font-size: 14px; color: #5d6779; }
    .wl-req a { font-weight: 800; color: #13294b; display: inline-flex; align-items: center; gap: 4px; }
    .wl-req a svg.i { width: 16px; height: 16px; transition: transform .2s; }
    .wl-req a:hover svg.i { transform: translateX(3px); }
    /* rich navy side behind the form */
    .wl-side { background:
        radial-gradient(520px 360px at 100% 0%, rgba(232,196,106,.28), transparent 62%),
        radial-gradient(480px 380px at 0% 100%, rgba(200,16,46,.34), transparent 65%),
        radial-gradient(700px 500px at 50% 45%, rgba(29,63,117,.55), transparent 70%),
        linear-gradient(160deg, #10264a 0%, #0a1a33 55%, #06122a 100%); color: #fff; }
    .wl-side__bg { background-image: radial-gradient(rgba(255,255,255,.12) 1px, transparent 1.3px); }
    .wl-side::after { content: ''; position: absolute; inset: 0; z-index: -1; pointer-events: none; background: repeating-linear-gradient(135deg, rgba(255,255,255,.025) 0 2px, transparent 2px 26px); }
    .wl-side .wl-card { box-shadow: 0 40px 80px -30px rgba(0,0,0,.7), 0 0 0 1px rgba(255,255,255,.04); }
    .wl-side .wl-orb { opacity: .7; }
    .wl-topbar, .wl-topbar a { color: rgba(255,255,255,.72) !important; }
    .wl-topbar a:hover { color: #e8c46a !important; }
    .wl-note { color: rgba(255,255,255,.5) !important; }
    .wl-side .wl-req { color: rgba(255,255,255,.7); }
    .wl-side .wl-req a { color: #e8c46a; }
    .wl-side .wl-trust div { background: rgba(255,255,255,.06); border-color: rgba(255,255,255,.12); color: rgba(255,255,255,.82); }
    .wl-side .wl-trust div svg.i { color: #e8c46a; }
    .wl-side .wl-trust div { transition: background .25s, transform .25s; }
    .wl-side .wl-trust div:hover { background: rgba(255,255,255,.11); transform: translateY(-2px); }
    /* photo panel: floating glass cards + delivery truck */
    .wl-glass { position: absolute; z-index: 3; display: flex; align-items: center; gap: 12px; padding: 13px 16px; border-radius: 16px; color: #fff; background: rgba(10,26,51,.55); border: 1px solid rgba(255,255,255,.18); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px); box-shadow: 0 22px 44px -20px rgba(0,0,0,.6); animation: wlFloat 6s ease-in-out infinite; }
    .wl-glass b { display: block; font-size: 14px; }
    .wl-glass span { font-size: 12px; color: #b8c3d8; }
    .wl-glass .ic { width: 38px; height: 38px; border-radius: 11px; display: grid; place-items: center; flex: none; }
    .wl-glass .ic svg.i { width: 19px; height: 19px; }
    .wl-glass--a { top: 120px; right: 44px; }
    .wl-glass--b { top: 210px; right: 120px; animation-delay: -3s; }
    .wl-road { position: absolute; left: 0; right: 0; bottom: 0; height: 58px; z-index: 2; pointer-events: none; overflow: hidden; }
    .wl-road::before { content: ''; position: absolute; left: 0; right: 0; bottom: 14px; height: 2px; background: repeating-linear-gradient(90deg, rgba(232,196,106,.55) 0 18px, transparent 18px 34px); animation: wlRoad 1s linear infinite; }
    .wl-van { position: absolute; bottom: 16px; left: -120px; width: 92px; height: 40px; animation: wlDrive 14s linear infinite; }
    @keyframes wlRoad { to { background-position: -34px 0; } }
    @keyframes wlDrive { 0% { left: -120px; } 100% { left: calc(100% + 40px); } }
    @media (max-width: 1279px) { .wl-glass--b { display: none; } }
    @media (max-width: 1023px) { .wl-glass { display: none; } .wl-road { height: 48px; } }
    @media (prefers-reduced-motion: reduce) {
        .wl *, .wl *::before, .wl *::after { animation-duration: .001ms !important; animation-iteration-count: 1 !important; transition-duration: .001ms !important; }
        .wl-rise, .wl-reveal { opacity: 1 !important; transform: none !important; }
    }
</style>
@endpush

@section('content')
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <symbol id="wl-truck" viewBox="0 0 24 24"><path d="M3 6h11v10H3z"/><path d="M14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/></symbol>
    <symbol id="wl-tag" viewBox="0 0 24 24"><path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.3"/></symbol>
    <symbol id="wl-receipt" viewBox="0 0 24 24"><path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2z"/><path d="M9 8h6M9 12h6"/></symbol>
    <symbol id="wl-headset" viewBox="0 0 24 24"><path d="M4 14v-2a8 8 0 0 1 16 0v2"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/></symbol>
    <symbol id="wl-shield" viewBox="0 0 24 24"><path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/></symbol>
    <symbol id="wl-lock" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></symbol>
    <symbol id="wl-mail" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M3 7l9 6 9-6"/></symbol>
    <symbol id="wl-check" viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></symbol>
    <symbol id="wl-arrow" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></symbol>
    <symbol id="wl-user" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></symbol>
    <symbol id="wl-cart" viewBox="0 0 24 24"><path d="M3 4h2.5l2.2 11h11l2-8H6.3"/><circle cx="9" cy="19.5" r="1.4"/><circle cx="18" cy="19.5" r="1.4"/></symbol>
    <symbol id="wl-box" viewBox="0 0 24 24"><path d="M12 3l8 4.5v9L12 21l-8-4.5v-9z"/><path d="M4 7.5l8 4.5 8-4.5M12 12v9"/></symbol>
    <symbol id="wl-phone" viewBox="0 0 24 24"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></symbol>
    <symbol id="wl-star" viewBox="0 0 24 24"><path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/></symbol>
    <symbol id="wl-refresh" viewBox="0 0 24 24"><path d="M20 11a8 8 0 0 0-14.5-4.5L4 8"/><path d="M4 4v4h4"/><path d="M4 13a8 8 0 0 0 14.5 4.5L20 16"/><path d="M20 20v-4h-4"/></symbol>
    <symbol id="wl-grid" viewBox="0 0 24 24"><rect x="4" y="4" width="7" height="7" rx="1.5"/><rect x="13" y="4" width="7" height="7" rx="1.5"/><rect x="4" y="13" width="7" height="7" rx="1.5"/><rect x="13" y="13" width="7" height="7" rx="1.5"/></symbol>
</svg>

<div class="wl">
    {{-- Hero: photo slider + login --}}
    <section class="wl-split">
        <div class="wl-photo">
            <img class="wl-photo__img is-on" src="https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?auto=format&fit=crop&w=1800&q=72" alt="" onerror="this.remove()">
            <img class="wl-photo__img" src="https://images.unsplash.com/photo-1553413077-190dd305871c?auto=format&fit=crop&w=1800&q=72" alt="" loading="lazy" onerror="this.remove()">
            <img class="wl-photo__img" src="https://images.unsplash.com/photo-1604719312566-8912e9227c6a?auto=format&fit=crop&w=1800&q=72" alt="" loading="lazy" onerror="this.remove()">
            <div class="wl-photo__shade"></div>
            <div class="wl-glass wl-glass--a" aria-hidden="true"><span class="ic" style="background:linear-gradient(145deg,#e0213f,#7c0c1f)"><svg class="i"><use href="#wl-tag"/></svg></span><div><b>Your account pricing</b><span>Case-pack &amp; volume deals</span></div></div>
            <div class="wl-glass wl-glass--b" aria-hidden="true"><span class="ic" style="background:linear-gradient(145deg,#e8c46a,#b8892a);color:#0a1a33"><svg class="i"><use href="#wl-truck"/></svg></span><div><b>Delivered on route day</b><span>Picked &amp; packed for you</span></div></div>
            <div class="wl-road" aria-hidden="true">
                <svg class="wl-van" viewBox="0 0 92 40"><rect x="2" y="6" width="54" height="26" rx="4" fill="#fff"/><rect x="2" y="24" width="54" height="4" fill="#c8102e"/><path d="M56 13h18l12 11v8H56z" fill="#e8c46a"/><path d="M62 16h10l7 7H62z" fill="#13294b" opacity=".8"/><circle cx="18" cy="33" r="5.5" fill="#0a1a33" stroke="#fff" stroke-width="2"/><circle cx="72" cy="33" r="5.5" fill="#0a1a33" stroke="#fff" stroke-width="2"/><text x="29" y="20" text-anchor="middle" font-size="7" font-weight="800" fill="#13294b" font-family="Arial" letter-spacing=".5">WHOLESALE</text></svg>
            </div>
            <div class="wl-photo__inner">
                <a href="{{ url('/') }}" class="flex items-center gap-3 min-w-0 wl-rise">
                    @if($authLogoUrl)
                        <img src="{{ $authLogoUrl }}" alt="{{ $store }}" class="h-11 w-auto max-w-[200px] object-contain brightness-0 invert">
                    @else
                        <span class="wl-mark shrink-0">{{ $shop['initial'] }}</span>
                        <span class="leading-tight min-w-0">
                            <span class="block font-extrabold text-[18px] truncate">{{ $store }}</span>
                            <span class="block text-[10px] font-bold uppercase tracking-[.22em] text-[#e8c46a]">Wholesale · USA</span>
                        </span>
                    @endif
                </a>
                <div class="mt-auto">
                    <span class="wl-pill wl-rise" style="--d:.1s"><svg class="i" style="width:14px;height:14px"><use href="#wl-box"/></svg>Wholesale warehouse · Licensed retailers</span>
                    <h1 class="serif wl-h1 mt-5 mb-5 wl-rise" style="--d:.2s">Buy by the case.<br><em>Save by the pallet.</em></h1>
                    <p class="text-[17px] text-white/75 max-w-[520px] wl-rise" style="--d:.3s">
                        {{ $shop['about_short'] ?: 'Tobacco, candy, snacks, drinks and general merchandise at case-pack pricing, picked, packed and delivered to your store.' }}
                    </p>
                    <div class="flex flex-wrap gap-2.5 mt-7 wl-rise" style="--d:.4s">
                        <span class="wl-tag"><svg class="i"><use href="#wl-box"/></svg>Case &amp; pallet pricing</span>
                        <span class="wl-tag"><svg class="i"><use href="#wl-truck"/></svg>Route-day delivery</span>
                        <span class="wl-tag"><svg class="i"><use href="#wl-shield"/></svg>Licensed B2B · 21+</span>
                    </div>
                    <div class="wl-photo__dots mt-9" aria-hidden="true"><i class="is-on"></i><i></i><i></i></div>
                </div>
            </div>
        </div>

        <div class="wl-side" id="signin">
            <span class="wl-side__bg" aria-hidden="true"></span>
            <span class="wl-orb" aria-hidden="true" style="width:320px;height:320px;right:-80px;top:8%;background:radial-gradient(circle,rgba(232,196,106,.7),transparent 70%)"></span>
            <span class="wl-orb" aria-hidden="true" style="width:280px;height:280px;left:-60px;bottom:10%;background:radial-gradient(circle,rgba(200,16,46,.35),transparent 70%);animation-delay:-8s"></span>
            <div class="wl-topbar flex items-center justify-between gap-3 text-[13px] text-[#5d6779] mb-auto pb-8">
                @if($shop['phone'])<a href="tel:{{ $shop['phone_tel'] }}" class="inline-flex items-center gap-2 font-semibold hover:text-[#0f1b2d]"><svg class="i" style="width:16px;height:16px;color:#c99a2e"><use href="#wl-phone"/></svg>{{ $shop['phone'] }}</a>@else<span></span>@endif
                <span class="flex gap-4 font-semibold"><a href="#why" class="hover:text-[#0f1b2d]">Why us</a><a href="{{ route('ecommerce.contact') }}" class="hover:text-[#0f1b2d]">Contact</a></span>
            </div>
            <div class="w-full max-w-[440px] mx-auto">
                    <form method="post" action="{{ route('ecommerce.login.post', absolute: false) }}" class="wl-card" data-wl-login>
                        @csrf
                        <div class="flex items-center justify-between gap-3 mb-5">
                            <span class="wl-mark text-white shrink-0">{{ $shop['initial'] }}</span>
                            <span class="wl-portal"><i></i>Secure wholesale portal</span>
                        </div>
                        <h2 class="serif text-[30px] font-semibold mb-1">Welcome back <span class="inline-block origin-[70%_70%] wl-wave">👋</span></h2>
                        <p class="text-sm text-[#5d6779] mb-6">Sign in to your wholesale account to see your pricing and place orders.</p>

                        @if($loginError)
                            <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $loginError }}</div>
                        @endif

                        <label class="block text-[13px] font-bold mb-1.5" for="wlLogin">Email or group login ID</label>
                        <div class="wl-inp mb-4">
                            <svg class="i"><use href="#wl-mail"/></svg>
                            <input id="wlLogin" name="login" value="{{ old('login') }}" required placeholder="you@yourstore.com" autocapitalize="none" autocomplete="username">
                        </div>
                        <label class="block text-[13px] font-bold mb-1.5" for="wlPassword">Password</label>
                        <div class="wl-inp mb-3">
                            <svg class="i"><use href="#wl-lock"/></svg>
                            <input id="wlPassword" type="password" name="password" required placeholder="••••••••" autocomplete="current-password">
                            <button type="button" class="wl-eye" data-wl-eye aria-label="Show password" aria-pressed="false"><svg class="i" style="width:18px;height:18px" viewBox="0 0 24 24"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                        <div class="flex items-center justify-between text-[13px] mb-5">
                            <label class="inline-flex items-center gap-2 text-[#5d6779]"><input type="checkbox" name="remember" value="1" class="rounded"> Keep me signed in</label>
                            <a href="{{ route('ecommerce.contact') }}" class="font-bold text-[#c8102e]">Forgot password?</a>
                        </div>
                        <button type="submit" class="wl-btn wl-btn-red w-full !py-4" data-wl-submit><span data-wl-label>Sign In to Store</span><span class="wl-spin" aria-hidden="true"></span><svg class="i"><use href="#wl-arrow"/></svg></button>
                        <div class="mt-5 flex gap-3 rounded-xl bg-[#f6f5f1] p-3.5 text-[13px] text-[#5d6779]">
                            <svg class="i" style="color:#c99a2e"><use href="#wl-shield"/></svg>
                            <div><b class="text-[#0f1b2d]">Registered customers only.</b> Need an account? Contact our sales team and we'll set you up.</div>
                        </div>
                    </form>
                    <div class="wl-req wl-rise" style="--d:.6s">New to {{ $store }}? <a href="{{ route('ecommerce.contact') }}">Request wholesale access<svg class="i"><use href="#wl-arrow"/></svg></a></div>
                    <div class="wl-trust wl-rise" style="--d:.7s">
                        <div><svg class="i"><use href="#wl-lock"/></svg>Secure sign-in</div>
                        <div><svg class="i"><use href="#wl-shield"/></svg>Licensed B2B only</div>
                        <div><svg class="i"><use href="#wl-headset"/></svg>US sales support</div>
                    </div>
            </div>
            <div class="wl-note mt-auto pt-8 text-center text-[12px] text-[#8b93a3]">Age-restricted products are sold to licensed retailers 21+ only.</div>
        </div>
    </section>
    <div class="wl-flag"></div>
    @if($landingCats->count())
        <div class="wl-ticker" aria-hidden="true">
            <div class="wl-ticker__track">
                @foreach([0, 1, 2, 3] as $copy)
                    @foreach($landingCats as $cat)<span class="wl-ticker__item">{{ $cat->name }}</span>@endforeach
                @endforeach
            </div>
        </div>
    @endif

    {{-- Features --}}
    <section id="why" class="py-20 lg:py-24">
        <div class="max-w-[1260px] mx-auto px-4 sm:px-6">
            <div class="text-center max-w-[680px] mx-auto mb-12">
                <div class="wl-eyebrow">Why {{ $store }}</div>
                <h2 class="serif wl-h2 mt-3 mb-3">Built for stores that buy by the case</h2>
                <p class="text-[#5d6779] text-[17px]">Everything your shelves need, from one dependable American distributor.</p>
            </div>
            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
                <div class="wl-feat"><div class="ic"><svg class="i"><use href="#wl-box"/></svg></div><h3 class="text-[18px] font-bold mb-2">Case &amp; Volume Pricing</h3><p class="text-[14.5px] text-[#5d6779]">Wholesale prices on full cases, with tier discounts applied to your account automatically.</p></div>
                <div class="wl-feat"><div class="ic"><svg class="i"><use href="#wl-truck"/></svg></div><h3 class="text-[18px] font-bold mb-2">Fast Fulfillment</h3><p class="text-[14.5px] text-[#5d6779]">Orders are picked quickly and delivered on your route day or shipped to your store.</p></div>
                <div class="wl-feat"><div class="ic"><svg class="i"><use href="#wl-receipt"/></svg></div><h3 class="text-[18px] font-bold mb-2">Invoices &amp; History</h3><p class="text-[14.5px] text-[#5d6779]">View orders, print or download invoices and keep your licenses on file, all in one place.</p></div>
                <div class="wl-feat"><div class="ic"><svg class="i"><use href="#wl-headset"/></svg></div><h3 class="text-[18px] font-bold mb-2">Real People</h3><p class="text-[14.5px] text-[#5d6779]">A sales team that knows your store, your brands and your reorder rhythm.</p></div>
            </div>
        </div>
    </section>

    {{-- How it works --}}
    <section id="how" class="py-20 lg:py-24 bg-[#efebe1]">
        <div class="max-w-[1260px] mx-auto px-4 sm:px-6">
            <div class="text-center max-w-[680px] mx-auto mb-12">
                <div class="wl-eyebrow">How It Works</div>
                <h2 class="serif wl-h2 mt-3">Restock in three simple steps</h2>
            </div>
            <div class="grid md:grid-cols-3 gap-5">
                <div class="wl-step"><span class="n">01</span><div class="ic"><svg class="i"><use href="#wl-user"/></svg></div><h3 class="text-[19px] font-bold mb-2">Sign in</h3><p class="text-[14.5px] text-[#5d6779]">Use the login we set up for your store. Your account pricing loads automatically.</p></div>
                <div class="wl-step"><span class="n">02</span><div class="ic"><svg class="i"><use href="#wl-cart"/></svg></div><h3 class="text-[19px] font-bold mb-2">Build your order</h3><p class="text-[14.5px] text-[#5d6779]">Browse by category or brand, search by SKU, or use Quick Order to paste a list.</p></div>
                <div class="wl-step"><span class="n">03</span><div class="ic"><svg class="i"><use href="#wl-truck"/></svg></div><h3 class="text-[19px] font-bold mb-2">We deliver</h3><p class="text-[14.5px] text-[#5d6779]">We pick, pack and deliver. Track every order from your account.</p></div>
            </div>
        </div>
    </section>

    {{-- Benefits --}}
    <section id="benefits" class="py-20 lg:py-24">
        <div class="max-w-[1260px] mx-auto px-4 sm:px-6 grid lg:grid-cols-2 gap-14 items-center">
            <div>
                <div class="wl-eyebrow">Member Benefits</div>
                <h2 class="serif wl-h2 mt-3 mb-6">More margin.<br>Less hassle.</h2>
                <ul class="divide-y divide-[#e6e2d8]">
                    <li class="flex gap-4 py-4"><span class="wl-ck"><svg class="i"><use href="#wl-check"/></svg></span><div><b class="block">Account-specific pricing</b><span class="text-[14.5px] text-[#5d6779]">Prices are shown only to signed-in, verified retailers.</span></div></li>
                    <li class="flex gap-4 py-4"><span class="wl-ck"><svg class="i"><use href="#wl-check"/></svg></span><div><b class="block">Promotions &amp; new arrivals</b><span class="text-[14.5px] text-[#5d6779]">See current deals and new products the moment they land.</span></div></li>
                    <li class="flex gap-4 py-4"><span class="wl-ck"><svg class="i"><use href="#wl-check"/></svg></span><div><b class="block">Quick reorder</b><span class="text-[14.5px] text-[#5d6779]">Order by SKU in seconds with Quick Order and your wishlist.</span></div></li>
                    <li class="flex gap-4 py-4"><span class="wl-ck"><svg class="i"><use href="#wl-check"/></svg></span><div><b class="block">Compliance built in</b><span class="text-[14.5px] text-[#5d6779]">Age-restricted products are sold to licensed retailers 21+ only.</span></div></li>
                </ul>
            </div>
            <div class="wl-panel" data-wl-reveal>
                <div class="relative text-[12px] font-extrabold uppercase tracking-[.14em] text-[#e8c46a] mb-5">Your account at a glance</div>
                <div class="relative grid grid-cols-2 gap-3">
                    <div class="box"><svg class="i mb-3" style="color:#e8c46a"><use href="#wl-tag"/></svg><b class="block">Your prices</b><span class="text-[13px] text-[#a9b6cf]">Set for your account</span></div>
                    <div class="box"><svg class="i mb-3" style="color:#e8c46a"><use href="#wl-refresh"/></svg><b class="block">Quick Order</b><span class="text-[13px] text-[#a9b6cf]">Order by SKU</span></div>
                    <div class="box"><svg class="i mb-3" style="color:#e8c46a"><use href="#wl-receipt"/></svg><b class="block">Invoices</b><span class="text-[13px] text-[#a9b6cf]">Print or download</span></div>
                    <div class="box"><svg class="i mb-3" style="color:#e8c46a"><use href="#wl-truck"/></svg><b class="block">Order tracking</b><span class="text-[13px] text-[#a9b6cf]">From pick to delivery</span></div>
                </div>
                @if($shop['address_line'] || $shop['email'])
                    <div class="box mt-3 text-sm text-[#c6d0e2]">
                        @if($shop['address_line'])<div>{{ $shop['address_line'] }}</div>@endif
                        @if($shop['email'])<a href="mailto:{{ $shop['email'] }}" class="text-white font-semibold break-all">{{ $shop['email'] }}</a>@endif
                    </div>
                @endif
            </div>
        </div>
    </section>

    @if($landingCats->count())
        <section class="pb-20">
            <div class="max-w-[1260px] mx-auto px-4 sm:px-6">
                <div class="text-center max-w-[680px] mx-auto mb-10">
                    <div class="wl-eyebrow">What We Carry</div>
                    <h2 class="serif wl-h2 mt-3">Top wholesale categories</h2>
                </div>
                @php($catBg = ['#1d3f75,#0a1a33', '#c8102e,#7c0c1f', '#c99a2e,#8a6512', '#0f766e,#064e47', '#334155,#0f172a', '#6d28d9,#3b0f86', '#8a5a1a,#4a2e0c', '#475569,#1e293b'])
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
                    @foreach($landingCats->values() as $i => $cat)
                        <div class="wl-cat" style="background:linear-gradient(140deg,{{ $catBg[$i % count($catBg)] }})">
                            <svg class="i" style="width:28px;height:28px;opacity:.9"><use href="#wl-grid"/></svg>
                            <b class="text-[16px] relative z-[1]">{{ $cat->name }}</b>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    <section class="pb-20">
        <div class="max-w-[1260px] mx-auto px-4 sm:px-6">
            <div class="wl-cta flex flex-wrap items-center justify-between gap-6">
                <div>
                    <h3 class="serif text-[clamp(26px,3vw,36px)] font-semibold">Already a customer? Your pricing is waiting.</h3>
                    <p class="text-white/80 mt-1">Sign in to see today's deals and place your next order.</p>
                </div>
                <a href="#signin" class="wl-btn bg-white text-[#c8102e]">Sign In Now<svg class="i"><use href="#wl-arrow"/></svg></a>
            </div>
        </div>
    </section>

    <footer class="bg-[#06122a] text-[#8c99b3] text-[13px]">
        <div class="max-w-[1260px] mx-auto px-4 sm:px-6 py-8 flex flex-wrap items-center justify-between gap-4">
            <span>© {{ date('Y') }} {{ $store }}. For licensed retailers only. Age-restricted products are sold to customers 21+.</span>
            <span class="flex flex-wrap gap-4">
                <a href="{{ route('ecommerce.page', 'privacy-policy') }}" class="hover:text-white">Privacy</a>
                <a href="{{ route('ecommerce.page', 'terms-of-service') }}" class="hover:text-white">Terms</a>
                <a href="{{ route('ecommerce.page', 'age-compliance') }}" class="hover:text-white">Age Compliance</a>
                <a href="{{ route('ecommerce.contact') }}" class="hover:text-white">Contact</a>
            </span>
        </div>
    </footer>
</div>
@endsection

@push('scripts')
<script>
    // Hero photos: cross-fade with a slow zoom.
    (function () {
        const imgs = [...document.querySelectorAll('.wl-photo__img')];
        const dots = [...document.querySelectorAll('.wl-photo__dots i')];
        if (imgs.length < 2) return;
        let i = 0;
        setInterval(() => {
            const live = imgs.filter((im) => im.isConnected);
            if (live.length < 2) return;
            i = (i + 1) % live.length;
            live.forEach((im, k) => { im.classList.remove('is-on'); if (k === i) { void im.offsetWidth; im.classList.add('is-on'); } });
            dots.forEach((d, k) => d.classList.toggle('is-on', k === i));
        }, 6000);
    })();

    // Scroll reveal for the info sections.
    (function () {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches || !('IntersectionObserver' in window)) return;
        const els = document.querySelectorAll('.wl-feat, .wl-step, .wl-cat, .wl-cta, .wl-h2, .wl-eyebrow, [data-wl-reveal], .wl ul > li');
        const io = new IntersectionObserver((entries) => entries.forEach((e) => {
            if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); }
        }), { rootMargin: '0px 0px -8% 0px', threshold: 0.1 });
        els.forEach((el) => {
            const sibs = el.parentElement ? [...el.parentElement.children] : [el];
            el.style.setProperty('--d', (Math.min(sibs.indexOf(el), 6) * 0.08) + 's');
            el.classList.add('wl-reveal');
            io.observe(el);
        });
    })();

    // Show the 21+ age check again after every new sign-in.
    document.querySelector('[data-wl-login]')?.addEventListener('submit', function () {
        try { localStorage.removeItem('gc_age_ok'); } catch (e) {}
        const btn = this.querySelector('[data-wl-submit]');
        if (btn) { btn.classList.add('is-loading'); btn.querySelector('[data-wl-label]').textContent = 'Signing in…'; }
    });

    // Show / hide password.
    document.querySelector('[data-wl-eye]')?.addEventListener('click', function () {
        const inp = document.getElementById('wlPassword');
        const show = inp.type === 'password';
        inp.type = show ? 'text' : 'password';
        this.setAttribute('aria-pressed', show ? 'true' : 'false');
        this.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
        this.style.color = show ? '#c8102e' : '';
    });
</script>
@endpush
