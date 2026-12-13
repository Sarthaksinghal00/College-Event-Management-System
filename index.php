<?php
// SRMS CET - Event Management Portal - Silver Jubilee 3D Edition

$tickerItems = [
    'Hackathon 4.0',
    'TECHVYOM 2026',
    'T-20 Cricket',
    'LaTeX Workshop',
    'Pharma Industry Visit',
    'Football Cup',
    'Women Challenges Panel',
];

$pillars = [
    ['num' => '01', 'icon' => 'A+', 'title' => 'Academic Excellence', 'desc' => 'AKTU affiliated, 11 premier departments, and NBA accredited programs.'],
    ['num' => '02', 'icon' => 'PL', 'title' => 'Placements 2024-25', 'desc' => '100+ recruiters on campus including TCS, EY, TATA, Axis, Vodafone, and more.'],
    ['num' => '03', 'icon' => 'IIC', 'title' => 'Research & IIC', 'desc' => 'Innovation, incubation, hackathons, and Rs 3.5 Cr scholarship support.'],
    ['num' => '04', 'icon' => '25', 'title' => 'Silver Jubilee Ready', 'desc' => '25 glorious years, strong alumni network, and a state-of-art campus.'],
];

$departments = [
    ['icon' => 'CS', 'title' => 'Computer Science & Engineering', 'abbr' => 'CSE'],
    ['icon' => 'AI', 'title' => 'CSE - Artificial Intelligence & ML', 'abbr' => 'CSE-AIML'],
    ['icon' => 'DS', 'title' => 'CSE - Data Science', 'abbr' => 'CSE-DS'],
    ['icon' => 'EC', 'title' => 'Electronics & Communication', 'abbr' => 'ECE'],
    ['icon' => 'EE', 'title' => 'Electrical & Electronics', 'abbr' => 'EEE'],
    ['icon' => 'ME', 'title' => 'Mechanical Engineering', 'abbr' => 'ME'],
    ['icon' => 'IT', 'title' => 'Information Technology', 'abbr' => 'IT'],
    ['icon' => 'PH', 'title' => 'Pharmacy - B.Pharm & M.Pharm', 'abbr' => 'PHARMA'],
    ['icon' => 'MG', 'title' => 'Management Science - BBA & MBA', 'abbr' => 'MBA'],
    ['icon' => 'CA', 'title' => 'Computer Application - BCA & MCA', 'abbr' => 'MCA'],
    ['icon' => 'BS', 'title' => 'Basic Science & Humanities', 'abbr' => 'BSH'],
];

$events = [
    ['tag' => 'TECH FEST', 'color' => '#e55a00', 'icon' => 'TV', 'date' => 'Mar 14', 'title' => 'TECHVYOM 2026 - Techverse', 'desc' => 'Annual innovation fiesta with workshops, ANSYS Multiphysics, hackathons, and keynotes.', 'venue' => 'Main Auditorium'],
    ['tag' => 'HACKATHON', 'color' => '#1a2e5a', 'icon' => 'H4', 'date' => 'Apr 02', 'title' => 'Hackathon 4.0 - 36 Hours', 'desc' => '57 teams, 205 coders, and a prize pool where ideas go real.', 'venue' => 'Block-C Labs'],
    ['tag' => 'SPORTS', 'color' => '#7b2d42', 'icon' => 'T20', 'date' => 'Apr 04', 'title' => 'Shri Ram Murti Memorial T-20', 'desc' => 'Season 6, 12 teams, and ten nights of pure cricketing adrenaline.', 'venue' => 'SRMS Cricket Stadium'],
    ['tag' => 'WORKSHOP', 'color' => '#1a3a5c', 'icon' => 'LX', 'date' => 'Apr 15', 'title' => '5-Day LaTeX Workshop', 'desc' => 'A national learning movement from code to clarity for engineers.', 'venue' => 'Mech Dept with IIC'],
    ['tag' => 'SPORTS', 'color' => '#b8860b', 'icon' => 'FC', 'date' => 'Apr 20', 'title' => 'Inter-School Football Cup', 'desc' => '14 teams, 6 days, and the pitch is set with rising energy.', 'venue' => 'SRMS Football Stadium'],
    ['tag' => 'CONCLAVE', 'color' => '#4b0082', 'icon' => 'WP', 'date' => 'Apr 16', 'title' => 'Women Challenges Panel', 'desc' => 'Real conversations on real challenges and stories that stay with you.', 'venue' => 'ICC, CET Bareilly'],
];

$recruitersRow1 = ['TCS', 'Wipro', 'Infosys', 'HCL', 'Axis Bank', 'EY', 'Vodafone Idea', 'Jaypee Group', 'IndusInd Bank'];
$recruitersRow2 = ['Appsquadz', 'Escorts Kubota', 'Shriram Finance', 'Bajaj Allianz', 'Intellipaat', 'Accenture', 'Deloitte', 'KPMG'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SRMS CET - Event Management Portal</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        :root {
            --navy: #0d1b3e;
            --navy2: #162447;
            --orange: #e55a00;
            --orange2: #ff7722;
            --cream: #f0ebe1;
            --cream2: #e8e0d0;
            --gold: #c9a84c;
            --white: #ffffff;
            --muted: #7b8190;
            --ink: #09152f;
            --shadow: 0 22px 58px rgba(13, 27, 62, 0.18), 0 5px 16px rgba(13, 27, 62, 0.10);
            --shadow3d: 0 7px 0 rgba(8, 18, 43, 0.16), 0 28px 60px rgba(13, 27, 62, 0.22);
        }
        html { scroll-behavior: smooth; }
        body {
            min-height: 100vh;
            background: var(--cream);
            color: var(--ink);
            font-family: "Segoe UI", Arial, sans-serif;
            overflow-x: hidden;
        }
        body::before {
            content: "";
            position: fixed;
            inset: 0;
            pointer-events: none;
            background:
                linear-gradient(rgba(13, 27, 62, 0.025) 1px, transparent 1px),
                linear-gradient(90deg, rgba(13, 27, 62, 0.025) 1px, transparent 1px);
            background-size: 24px 24px;
            z-index: -2;
        }
        body::after {
            content: "";
            position: fixed;
            inset: 0;
            pointer-events: none;
            background:
                radial-gradient(circle at 82% 12%, rgba(229, 90, 0, 0.14), transparent 30rem),
                radial-gradient(circle at 8% 74%, rgba(13, 27, 62, 0.08), transparent 30rem);
            z-index: -1;
        }
        a { color: inherit; }
        .topbar {
            min-height: 36px;
            padding: 8px max(18px, calc((100% - 1180px) / 2));
            display: flex;
            justify-content: space-between;
            gap: 16px;
            color: rgba(255, 255, 255, 0.62);
            background: #071223;
            font-family: Consolas, monospace;
            font-size: 0.68rem;
            letter-spacing: 0.14em;
            text-transform: uppercase;
        }
        .topbar a { color: rgba(255,255,255,.7); text-decoration: none; }
        .nav {
            position: sticky;
            top: 0;
            z-index: 50;
            min-height: 78px;
            padding: 0 max(18px, calc((100% - 1180px) / 2));
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
            background: rgba(240, 235, 225, 0.92);
            border-bottom: 1px solid rgba(13, 27, 62, 0.08);
            backdrop-filter: blur(18px);
        }
        .logo {
            display: inline-flex;
            align-items: center;
            gap: 13px;
            text-decoration: none;
        }
        .logo-badge {
            width: 62px;
            height: 62px;
            display: block;
            border-radius: 50%;
            object-fit: contain;
            background: #fff;
            border: 2px solid rgba(201, 168, 76, 0.72);
            padding: 4px;
            box-shadow: 0 8px 0 rgba(7,18,35,.16), 0 18px 28px rgba(13,27,62,.20), inset 0 2px 0 rgba(255,255,255,.95);
            transform-style: preserve-3d;
            transition: transform .25s ease;
        }
        .logo:hover .logo-badge { transform: rotateY(18deg) rotateX(8deg) translateY(-3px); }
        .logo-text strong {
            display: block;
            color: var(--navy);
            font-family: Georgia, serif;
            font-size: 1.25rem;
            letter-spacing: -.02em;
        }
        .logo-text em { color: var(--orange); font-style: normal; }
        .logo-text small {
            display: block;
            margin-top: 5px;
            color: var(--muted);
            font-family: Consolas, monospace;
            font-size: .64rem;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        .nav-links { display: flex; list-style: none; gap: 28px; }
        .nav-links a { text-decoration: none; color: var(--navy); font-size: .88rem; font-weight: 700; }
        .nav-cta,
        .btn,
        .door-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            border-radius: 999px;
            text-decoration: none;
            font-weight: 800;
            transition: transform .22s ease, box-shadow .22s ease, background .22s ease;
        }
        .nav-cta {
            min-height: 48px;
            padding: 0 24px;
            color: white;
            background: var(--navy);
            box-shadow: 0 7px 0 #071223, 0 20px 34px rgba(13,27,62,.26), inset 0 1px 0 rgba(255,255,255,.18);
        }
        .nav-cta:hover,
        .btn:hover,
        .door-btn:hover {
            transform: translateY(-4px) rotateX(5deg);
        }
        .hero {
            position: relative;
            min-height: calc(100vh - 114px);
            padding: 86px max(18px, calc((100% - 1180px) / 2)) 58px;
            display: grid;
            grid-template-columns: minmax(0, 1fr) 360px;
            gap: 50px;
            align-items: center;
            overflow: hidden;
        }
        .hero-copy { position: relative; z-index: 2; }
        .pill {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 28px;
            padding: 8px 18px;
            border-radius: 999px;
            background: #fff;
            border: 1px solid rgba(13, 27, 62, .1);
            color: var(--navy);
            font-family: Consolas, monospace;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .12em;
            text-transform: uppercase;
            box-shadow: var(--shadow3d);
        }
        .pill::before {
            content: "";
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--orange);
            box-shadow: 0 0 12px var(--orange);
        }
        h1 {
            max-width: 760px;
            color: var(--navy);
            font-family: Georgia, serif;
            font-size: 6.2rem;
            line-height: .9;
            letter-spacing: -.055em;
            margin-bottom: 18px;
        }
        h1 em {
            color: var(--orange);
            font-style: italic;
        }
        .hero-college {
            color: var(--navy);
            font-family: Georgia, serif;
            font-size: 1.22rem;
            margin-bottom: 8px;
        }
        .hero-location {
            color: var(--muted);
            font-family: Consolas, monospace;
            font-size: .74rem;
            letter-spacing: .16em;
            text-transform: uppercase;
            margin-bottom: 26px;
        }
        .hero-desc {
            max-width: 620px;
            color: rgba(13, 27, 62, .66);
            font-size: 1.05rem;
            line-height: 1.75;
            margin-bottom: 30px;
        }
        .actions { display: flex; flex-wrap: wrap; gap: 14px; }
        .btn {
            min-height: 52px;
            padding: 0 26px;
            color: #fff;
            background: var(--navy);
            box-shadow: 0 7px 0 #071223, 0 20px 32px rgba(13,27,62,.25);
        }
        .btn-accent {
            background: var(--orange);
            box-shadow: 0 7px 0 #a74000, 0 20px 32px rgba(229,90,0,.25);
        }
        .btn-ghost {
            color: var(--navy);
            background: transparent;
            border: 1.5px solid rgba(13, 27, 62, .22);
            box-shadow: 0 6px 0 rgba(13,27,62,.08), 0 16px 28px rgba(13,27,62,.07);
        }
        .hero-stats {
            display: grid;
            grid-template-columns: repeat(4, minmax(96px, 1fr));
            gap: 28px;
            max-width: 760px;
            margin-top: 48px;
            padding-top: 30px;
            border-top: 1px solid rgba(13,27,62,.12);
        }
        .hero-stat strong {
            display: block;
            color: var(--navy);
            font-family: Georgia, serif;
            font-size: 2.2rem;
            line-height: 1;
        }
        .hero-stat span {
            display: block;
            margin-top: 9px;
            color: var(--muted);
            font-family: Consolas, monospace;
            font-size: .62rem;
            font-weight: 800;
            letter-spacing: .1em;
            text-transform: uppercase;
        }
        .hero-stage {
            min-height: 440px;
            position: relative;
            perspective: 1100px;
        }
        .floating-card,
        .jubilee {
            position: absolute;
            transform-style: preserve-3d;
        }
        .floating-card {
            min-width: 160px;
            padding: 16px 20px;
            color: white;
            background: var(--navy);
            border-radius: 14px;
            box-shadow: 0 9px 0 #071223, 0 28px 50px rgba(13,27,62,.28), inset 0 1px 0 rgba(255,255,255,.18);
            font-size: .82rem;
            font-weight: 800;
        }
        .floating-card small {
            display: block;
            margin-bottom: 4px;
            color: rgba(255,255,255,.65);
            font-family: Consolas, monospace;
            font-size: .62rem;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        .card-one { top: 32px; left: 24px; transform: rotateY(-16deg) rotateX(7deg); }
        .card-two { right: 8px; bottom: 70px; background: var(--orange); box-shadow: 0 9px 0 #a74000, 0 28px 50px rgba(229,90,0,.24); transform: rotateY(15deg) rotateX(-6deg); }
        .card-three { left: 0; bottom: 20px; transform: rotateY(-10deg) rotateX(-5deg); }
        .jubilee {
            top: 154px;
            right: 88px;
            width: 150px;
            height: 150px;
            display: grid;
            place-items: center;
            align-content: center;
            border-radius: 50%;
            color: white;
            background: var(--navy);
            border: 4px solid var(--gold);
            box-shadow: 0 13px 0 #071223, 0 36px 58px rgba(13,27,62,.30), inset 0 2px 0 rgba(255,255,255,.18);
            transform: rotateY(-16deg) rotateX(8deg);
        }
        .jubilee strong {
            color: var(--gold);
            font-family: Georgia, serif;
            font-size: 3rem;
            line-height: 1;
        }
        .jubilee span {
            font-family: Consolas, monospace;
            font-size: .72rem;
            letter-spacing: .14em;
            text-transform: uppercase;
        }
        .ticker {
            padding: 24px 0;
            overflow: hidden;
            color: #fff;
            background: var(--navy);
            border-top: 3px solid var(--orange);
            border-bottom: 3px solid var(--orange);
            box-shadow: inset 0 10px 0 rgba(255,255,255,.04), inset 0 -12px 0 rgba(0,0,0,.12);
        }
        .ticker-track {
            display: flex;
            width: max-content;
            animation: ticker 34s linear infinite;
        }
        .ticker span {
            display: inline-flex;
            align-items: center;
            gap: 36px;
            padding: 0 40px;
            font-family: Georgia, serif;
            font-size: 2.6rem;
            font-weight: 900;
            white-space: nowrap;
            text-shadow: 0 3px 0 rgba(0,0,0,.18), 0 14px 24px rgba(0,0,0,.22);
        }
        .ticker i { color: var(--orange); font-style: normal; }
        @keyframes ticker { to { transform: translateX(-50%); } }
        .section {
            padding: 88px max(18px, calc((100% - 1180px) / 2));
        }
        .section-head {
            display: grid;
            grid-template-columns: 1fr minmax(280px, 470px);
            gap: 40px;
            align-items: end;
            margin-bottom: 44px;
        }
        .eyebrow {
            display: block;
            margin-bottom: 16px;
            color: var(--orange);
            font-family: Consolas, monospace;
            font-size: .72rem;
            font-weight: 800;
            letter-spacing: .18em;
            text-transform: uppercase;
        }
        h2 {
            color: var(--navy);
            font-family: Georgia, serif;
            font-size: 3.5rem;
            line-height: 1;
            letter-spacing: -.04em;
        }
        h2 em { color: var(--orange); font-style: italic; }
        .section-head p,
        .text-muted {
            color: rgba(13,27,62,.62);
            line-height: 1.7;
        }
        .grid-4,
        .dept-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 20px;
        }
        .pillar-card,
        .dept-card,
        .event-card,
        .door-card {
            position: relative;
            border-radius: 18px;
            transform-style: preserve-3d;
            transition: transform .26s ease, box-shadow .26s ease, border-color .26s ease;
        }
        .pillar-card,
        .dept-card {
            min-height: 210px;
            padding: 26px;
            background: rgba(255,255,255,.76);
            border: 1px solid rgba(255,255,255,.8);
            box-shadow: var(--shadow3d), inset 0 1px 0 rgba(255,255,255,.9);
        }
        .pillar-card:hover,
        .dept-card:hover,
        .event-card:hover {
            transform: translateY(-10px) rotateX(4deg) rotateY(-3deg);
            box-shadow: 0 12px 0 rgba(8,18,43,.14), 0 36px 66px rgba(13,27,62,.23);
        }
        .icon {
            width: 50px;
            height: 50px;
            display: grid;
            place-items: center;
            margin-bottom: 22px;
            border-radius: 14px;
            color: var(--gold);
            background: var(--navy);
            font-weight: 900;
            box-shadow: 0 7px 0 #071223, 0 16px 24px rgba(13,27,62,.23);
        }
        .pillar-card small {
            color: var(--orange);
            font-family: Consolas, monospace;
            font-weight: 800;
        }
        .pillar-card h3,
        .dept-card h3,
        .event-card h3,
        .door-card h3 {
            margin: 12px 0 10px;
            color: var(--navy);
            font-family: Georgia, serif;
            font-size: 1.22rem;
        }
        .pillar-card p,
        .dept-card small,
        .event-card p,
        .door-card li {
            color: rgba(13,27,62,.62);
            line-height: 1.65;
        }
        .doors {
            background: #fff;
        }
        .door-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 24px;
        }
        .door-card {
            min-height: 390px;
            padding: 34px;
            overflow: hidden;
            box-shadow: var(--shadow3d);
        }
        .door-admin {
            color: white;
            background: var(--navy);
        }
        .door-faculty {
            background: var(--cream2);
            border: 1px solid rgba(13,27,62,.1);
        }
        .door-admin h3,
        .door-admin li {
            color: white;
        }
        .door-card ul {
            list-style: none;
            display: grid;
            gap: 10px;
            margin: 24px 0 30px;
        }
        .door-card li::before {
            content: "-> ";
            color: var(--orange);
            font-weight: 900;
        }
        .door-btn {
            min-height: 46px;
            width: 100%;
            color: white;
            background: var(--orange);
            box-shadow: 0 7px 0 #a74000, 0 20px 32px rgba(229,90,0,.22);
        }
        .door-faculty .door-btn {
            background: var(--navy);
            box-shadow: 0 7px 0 #071223, 0 20px 32px rgba(13,27,62,.22);
        }
        .departments {
            background: #fff;
        }
        .degree-pills {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: flex-end;
        }
        .degree-pills span,
        .company {
            padding: 8px 16px;
            border-radius: 999px;
            background: var(--cream);
            border: 1px solid rgba(13,27,62,.1);
            color: var(--navy);
            font-family: Consolas, monospace;
            font-size: .68rem;
            font-weight: 800;
        }
        .dept-card {
            background: var(--cream);
        }
        .dept-card:hover {
            background: var(--navy);
        }
        .dept-card:hover h3,
        .dept-card:hover small {
            color: white;
        }
        .dept-explore {
            display: inline-flex;
            margin-top: 20px;
            color: var(--orange);
            text-decoration: none;
            font-weight: 900;
        }
        .events-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 24px;
        }
        .event-card {
            overflow: hidden;
            background: #fff;
            box-shadow: var(--shadow3d);
        }
        .event-thumb {
            min-height: 168px;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            color: rgba(255,255,255,.78);
            font-size: 3rem;
            font-weight: 900;
            box-shadow: inset 0 -18px 28px rgba(0,0,0,.14);
        }
        .event-tag,
        .event-date {
            position: absolute;
            top: 18px;
            padding: 7px 12px;
            border-radius: 999px;
            font-size: .66rem;
            font-family: Consolas, monospace;
            font-weight: 900;
            letter-spacing: .1em;
            text-transform: uppercase;
        }
        .event-tag {
            left: 18px;
            color: white;
            background: rgba(0,0,0,.18);
        }
        .event-date {
            right: 18px;
            color: var(--navy);
            background: white;
        }
        .event-body {
            padding: 22px;
        }
        .event-venue {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            margin-top: 22px;
            padding-top: 16px;
            border-top: 1px dashed rgba(13,27,62,.16);
            color: var(--muted);
            font-family: Consolas, monospace;
            font-size: .66rem;
            font-weight: 800;
            letter-spacing: .08em;
            text-transform: uppercase;
        }
        .placements {
            background: linear-gradient(135deg, #fff 0%, #fff8f0 100%);
        }
        .placement-inner {
            display: grid;
            grid-template-columns: 420px 1fr;
            gap: 64px;
            align-items: center;
        }
        .placement-stats {
            display: flex;
            flex-wrap: wrap;
            gap: 24px;
            margin-top: 26px;
        }
        .placement-stats div {
            padding-left: 14px;
            border-left: 3px solid var(--orange);
        }
        .placement-stats strong {
            display: block;
            color: var(--navy);
            font-family: Georgia, serif;
            font-size: 1.5rem;
        }
        .placement-stats span {
            color: var(--muted);
            font-family: Consolas, monospace;
            font-size: .62rem;
            font-weight: 800;
            text-transform: uppercase;
        }
        .company-cloud {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
        }
        .company {
            box-shadow: 0 5px 0 rgba(13,27,62,.08), 0 14px 24px rgba(13,27,62,.08);
        }
        .company:nth-child(n+8) {
            color: #fff;
            background: var(--navy);
        }
        .cta {
            padding: 88px max(18px, calc((100% - 1180px) / 2));
            display: grid;
            grid-template-columns: 1fr 430px;
            gap: 58px;
            color: #fff;
            background: linear-gradient(135deg, var(--navy) 0%, #1a2e5a 58%, #071223 100%);
        }
        .cta h2 {
            color: #fff;
        }
        .cta p,
        .contact-list a,
        .contact-list li {
            color: rgba(255,255,255,.66);
        }
        .contact-list {
            list-style: none;
            display: grid;
            gap: 18px;
            line-height: 1.6;
        }
        .footer {
            padding: 20px max(18px, calc((100% - 1180px) / 2));
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
            color: rgba(255,255,255,.45);
            background: #050e1f;
            border-top: 1px solid rgba(255,255,255,.1);
            font-family: Consolas, monospace;
            font-size: .62rem;
            letter-spacing: .12em;
            text-transform: uppercase;
        }
        .footer a {
            color: rgba(255,255,255,.86);
            text-decoration: none;
            border-bottom: 1px solid var(--orange);
        }
        @media (max-width: 960px) {
            .topbar { display: none; }
            .nav { align-items: flex-start; flex-direction: column; padding-top: 14px; padding-bottom: 14px; }
            .nav-links { gap: 16px; overflow-x: auto; width: 100%; }
            .hero,
            .section-head,
            .placement-inner,
            .cta {
                grid-template-columns: 1fr;
            }
            .hero-stage { min-height: 300px; }
            h1 { font-size: 4rem; }
            h2 { font-size: 2.7rem; }
            .grid-4,
            .dept-grid,
            .events-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .door-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 620px) {
            .nav-links { display: none; }
            h1 { font-size: 3.1rem; }
            h2 { font-size: 2.25rem; }
            .hero-stats,
            .grid-4,
            .dept-grid,
            .events-grid {
                grid-template-columns: 1fr;
            }
            .ticker span {
                font-size: 2rem;
                padding: 0 24px;
                gap: 24px;
            }
        }
    </style>
</head>
<body>
    <div class="topbar">
        <span>SRMS Trust - ESTD 2000 - Bareilly, U.P.</span>
        <span><a href="tel:+917055999555">Phone: +91 70559 99555</a> | WhatsApp Admissions</span>
    </div>

    <nav class="nav">
        <a class="logo" href="index.php">
            <img class="logo-badge" src="assets/img/srms-trust-logo.png" alt="Shri Ram Murti Smarak Trust logo">
            <span class="logo-text">
                <strong>SRMS<em>CET</em></strong>
                <small>Bareilly - EST. 2000</small>
            </span>
        </a>
        <ul class="nav-links">
            <li><a href="#about">About</a></li>
            <li><a href="#departments">Departments</a></li>
            <li><a href="#events">Events</a></li>
            <li><a href="#placements">Placements</a></li>
            <li><a href="#portal">Portal</a></li>
        </ul>
        <a class="nav-cta" href="#portal">Login -></a>
    </nav>

    <main>
        <section class="hero" id="about">
            <div class="hero-copy">
                <span class="pill">Silver Jubilee - Celebrating 25 Years</span>
                <h1>Event Management<br><em>Portal.</em></h1>
                <p class="hero-college">Shri Ram Murti Smarak College of Engineering &amp; Technology</p>
                <p class="hero-location">Bareilly - Uttar Pradesh - India</p>
                <p class="hero-desc">One control room for every campus moment - from Hackathon 4.0 and TECHVYOM Techverse to inter-school cricket and pharma industry visits. Sign in as Admin or Faculty to orchestrate it all.</p>
                <div class="actions">
                    <a class="btn btn-accent" href="#portal">Enter Portal -></a>
                    <a class="btn btn-ghost" href="#events">Browse campus events -></a>
                </div>
                <div class="hero-stats">
                    <div class="hero-stat"><strong>25+</strong><span>Years Legacy</span></div>
                    <div class="hero-stat"><strong>11</strong><span>Departments</span></div>
                    <div class="hero-stat"><strong>100+</strong><span>Recruiters</span></div>
                    <div class="hero-stat"><strong>Rs 3.5Cr</strong><span>Scholarships</span></div>
                </div>
            </div>
            <div class="hero-stage" aria-hidden="true">
                <div class="floating-card card-one"><small>AKTU</small>Affiliated - 2000</div>
                <div class="jubilee"><strong>25</strong><span>Years</span></div>
                <div class="floating-card card-two"><small>Placement</small>TCS - TATA - EY</div>
                <div class="floating-card card-three"><small>NAAC</small>Accredited</div>
            </div>
        </section>

        <section class="ticker" aria-label="Campus event ticker">
            <div class="ticker-track">
                <?php for ($loop = 0; $loop < 2; $loop++): ?>
                    <?php foreach ($tickerItems as $item): ?>
                        <span><?php echo htmlspecialchars($item); ?><i>*</i></span>
                    <?php endforeach; ?>
                <?php endfor; ?>
            </div>
        </section>

        <section class="section">
            <div class="section-head">
                <div>
                    <span class="eyebrow">// 01 - Pillars of Excellence</span>
                    <h2>Built over <em>twenty-five</em> years.</h2>
                </div>
                <p>From academic rigor to placement powerhouse, every pillar holds a story worth a chapter in itself.</p>
            </div>
            <div class="grid-4">
                <?php foreach ($pillars as $pillar): ?>
                    <article class="pillar-card">
                        <div class="icon"><?php echo htmlspecialchars($pillar['icon']); ?></div>
                        <small><?php echo htmlspecialchars($pillar['num']); ?></small>
                        <h3><?php echo htmlspecialchars($pillar['title']); ?></h3>
                        <p><?php echo htmlspecialchars($pillar['desc']); ?></p>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="section doors" id="portal">
            <div class="section-head">
                <div>
                    <span class="eyebrow">// 02 - Portal Access</span>
                    <h2>Two doors.<br>One <em>well-run</em> campus.</h2>
                </div>
                <p>Sign in with your SRMS CET credentials. Admin and Faculty accounts have different workspaces tuned to each role.</p>
            </div>
            <div class="door-grid">
                <article class="door-card door-admin">
                    <div class="icon">01</div>
                    <h3>Admin</h3>
                    <ul>
                        <li>Full event lifecycle management</li>
                        <li>Faculty and department oversight</li>
                        <li>Analytics and reporting dashboard</li>
                        <li>Approvals and compliance tracking</li>
                    </ul>
                    <a class="door-btn" href="admin/login.php">Admin Login -></a>
                </article>
                <article class="door-card door-faculty">
                    <div class="icon">02</div>
                    <h3>Faculty</h3>
                    <ul>
                        <li>Manage assigned event proposals</li>
                        <li>Track student participation</li>
                        <li>Upload scores and schedules</li>
                        <li>View deadlines and approvals</li>
                    </ul>
                    <a class="door-btn" href="faculty/login.php">Faculty Login -></a>
                </article>
            </div>
        </section>

        <section class="section departments" id="departments">
            <div class="section-head">
                <div>
                    <span class="eyebrow">// 03 - 11 Disciplines</span>
                    <h2>One campus.</h2>
                </div>
                <div class="degree-pills">
                    <?php foreach (['B.Tech', 'M.Tech', 'B.Pharm', 'MBA', 'BCA', 'MCA', 'BBA'] as $degree): ?>
                        <span><?php echo htmlspecialchars($degree); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="dept-grid">
                <?php foreach ($departments as $department): ?>
                    <article class="dept-card">
                        <div class="icon"><?php echo htmlspecialchars($department['icon']); ?></div>
                        <h3><?php echo htmlspecialchars($department['title']); ?></h3>
                        <small><?php echo htmlspecialchars($department['abbr']); ?></small>
                        <a class="dept-explore" href="https://srms.ac.in/cet/">Explore -></a>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="section" id="events">
            <div class="section-head">
                <div>
                    <span class="eyebrow">// 04 - Campus Activity</span>
                    <h2>Campus is buzzing.</h2>
                </div>
                <p>Updated - <?php echo date('d M Y'); ?></p>
            </div>
            <div class="events-grid">
                <?php foreach ($events as $event): ?>
                    <article class="event-card">
                        <div class="event-thumb" style="background: <?php echo htmlspecialchars($event['color']); ?>">
                            <span class="event-tag"><?php echo htmlspecialchars($event['tag']); ?></span>
                            <span class="event-date"><?php echo htmlspecialchars($event['date']); ?></span>
                            <?php echo htmlspecialchars($event['icon']); ?>
                        </div>
                        <div class="event-body">
                            <h3><?php echo htmlspecialchars($event['title']); ?></h3>
                            <p><?php echo htmlspecialchars($event['desc']); ?></p>
                            <div class="event-venue">
                                <span><?php echo htmlspecialchars($event['venue']); ?></span>
                                <a href="registration.php">-></a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="section placements" id="placements">
            <div class="placement-inner">
                <div>
                    <span class="eyebrow">// 05 - Placements 2024-25</span>
                    <h2>Careers start <em>here.</em></h2>
                    <p class="text-muted" style="margin-top: 18px;">A thriving placement cell with 100+ recruiters on campus and alumni shaping global corporates - from TCS and EY to TATA, Axis Bank, and Vodafone Idea.</p>
                    <div class="placement-stats">
                        <div><strong>98%</strong><span>Placement Rate</span></div>
                        <div><strong>Rs 22 LPA</strong><span>Highest Package</span></div>
                        <div><strong>100+</strong><span>Recruiters</span></div>
                    </div>
                </div>
                <div class="company-cloud">
                    <?php foreach (array_merge($recruitersRow1, $recruitersRow2) as $company): ?>
                        <span class="company"><?php echo htmlspecialchars($company); ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>

        <section class="cta">
            <div>
                <span class="eyebrow">SRMS CET Bareilly</span>
                <h2>Hosting a campus event?<br><em>Let the portal take over.</em></h2>
                <p style="margin: 24px 0; line-height: 1.7;">From a 30-seat workshop in Block-C to a 5,000-strong cricket tournament at SRMS Stadium - the portal scales beautifully.</p>
                <div class="actions">
                    <a class="btn btn-accent" href="#portal">Enter Portal -></a>
                    <a class="btn btn-ghost" style="color: white; border-color: rgba(255,255,255,.28);" href="#events">Browse Events -></a>
                </div>
            </div>
            <ul class="contact-list">
                <li>LOC: Shri Ram Murti Smarak College of Engineering & Technology, 13.5 km Stone, Bareilly-Nainital Road, Bhojipura, Bareilly, U.P. 243202</li>
                <li><a href="tel:+917055999555">TEL: +91 70559 99555 - Admissions</a></li>
                <li><a href="#">WA: +91 94587 02000 - WhatsApp</a></li>
                <li><a href="mailto:events@srmscetbly.edu.in">MAIL: events@srmscetbly.edu.in -></a></li>
            </ul>
        </section>
    </main>

    <footer class="footer">
        <span>&copy; <?php echo date('Y'); ?> SRMS CET - Event Management Portal - V1.0 - Developed by <a href="https://sarthaksinghal.co.in">Sarthak Singhal MCA - 2year</a></span>
        <span>Guided by MR Ankur Gupta (Asst Prof), SRMSCET Bareilly</span>
    </footer>
</body>
</html>
