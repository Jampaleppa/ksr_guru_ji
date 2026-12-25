<?php
declare(strict_types=1);

$ksr_active = 'watchtower';
$ksr_depth = 0;
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#0b1f3a">
    <title>Ecosystem Watchtower | KSR GURU JI</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="partials/brandbar.css">
    <style>
        :root { color-scheme: light; --ink:#15263b; --muted:#607187; --line:#dce5ee; --teal:#087f75; }
        * { box-sizing:border-box; }
        body { margin:0; min-height:100vh; background:#f3f7fb; color:var(--ink); font:15px/1.5 Inter,system-ui,sans-serif; }
        .log-nav { position:sticky; top:0; z-index:10; background:#312e81; padding:0 20px; box-shadow:0 5px 18px #17255420; }
        .log-nav-inner { max-width:1200px; margin:auto; display:flex; align-items:center; justify-content:space-between; gap:20px; }
        .log-nav strong { color:#fff; font-size:1rem; white-space:nowrap; }
        .log-nav-links { display:flex; gap:4px; overflow:auto; padding:10px 0; }
        .log-nav a { color:#c7d2fe; text-decoration:none; padding:9px 11px; border-radius:8px; font-size:.84rem; font-weight:700; white-space:nowrap; }
        .log-nav a:hover,.log-nav a[aria-current="page"] { color:#fff; background:#4338ca; }
        main { width:min(1100px,calc(100% - 32px)); margin:36px auto 64px; }
        .hero { padding:30px; border-radius:18px; color:#fff; background:linear-gradient(120deg,#172554,#0f766e); box-shadow:0 14px 34px #0f172a20; }
        .hero-icon { width:48px; height:48px; display:grid; place-items:center; border-radius:14px; background:#ffffff20; font-size:1.25rem; }
        h1 { margin:16px 0 8px; font-size:clamp(1.65rem,4vw,2.35rem); line-height:1.15; }
        .hero p { max-width:680px; margin:0; color:#e0f2fe; }
        .section-title { margin:30px 0 14px; font-size:1.15rem; }
        .tools { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:14px; }
        .tool { display:flex; gap:14px; align-items:flex-start; min-height:132px; padding:20px; border:1px solid var(--line); border-radius:14px; background:#fff; color:inherit; text-decoration:none; box-shadow:0 5px 16px #0f172a08; transition:transform .15s,box-shadow .15s,border-color .15s; }
        .tool:hover { transform:translateY(-2px); border-color:#99c8c3; box-shadow:0 10px 24px #0f172a12; }
        .tool-icon { flex:0 0 42px; height:42px; display:grid; place-items:center; border-radius:12px; background:#e6f4f2; color:var(--teal); font-size:1.1rem; }
        .tool h2 { margin:1px 0 5px; font-size:1rem; }
        .tool p { margin:0; color:var(--muted); font-size:.87rem; }
        .tool .arrow { display:block; margin-top:12px; color:var(--teal); font-size:.82rem; font-weight:800; }
        .note { margin:18px 0 0; color:var(--muted); font-size:.85rem; }
        @media(max-width:800px) { .tools { grid-template-columns:repeat(2,minmax(0,1fr)); } .log-nav-inner { display:block; } .log-nav strong { display:block; padding-top:12px; } }
        @media(max-width:540px) { main { margin-top:20px; } .hero { padding:23px; } .tools { grid-template-columns:1fr; } .tool { min-height:0; } }
    </style>
</head>
<body>
    <?php require __DIR__ . '/partials/brandbar.php'; ?>
    <nav class="log-nav" aria-label="Logistics navigation">
        <div class="log-nav-inner">
            <strong><i class="fas fa-satellite-dish" aria-hidden="true"></i> Operations</strong>
            <div class="log-nav-links">
                <a href="logistics-command.php">Command Center</a>
                <a href="delivery-dashboard.php">Delivery</a>
                <a href="pharmacy-orders.php">Pharmacy Orders</a>
                <a href="driver-dashboard.php">Driver Tracking</a>
                <a href="ambulance-acute-care.php">Ambulance</a>
                <a href="master-ecosystem-watchtower.php" aria-current="page">Watchtower</a>
                <a href="analytics-dashboard.php">Analytics</a>
            </div>
        </div>
    </nav>
    <main>
        <section class="hero">
            <div class="hero-icon"><i class="fas fa-tower-broadcast" aria-hidden="true"></i></div>
            <h1>Ecosystem Watchtower</h1>
            <p>Open the operations pages for delivery, pharmacy fulfilment, driver tracking, emergency routing, and analytics from one place.</p>
        </section>
        <h2 class="section-title">Operations pages</h2>
        <div class="tools">
            <a class="tool" href="logistics-command.php"><span class="tool-icon"><i class="fas fa-satellite-dish" aria-hidden="true"></i></span><span><h2>Logistics Command Center</h2><p>Open the logistics overview and dispatch workspace.</p><span class="arrow">Open command center <i class="fas fa-arrow-right" aria-hidden="true"></i></span></span></a>
            <a class="tool" href="delivery-dashboard.php"><span class="tool-icon"><i class="fas fa-truck-fast" aria-hidden="true"></i></span><span><h2>Delivery Operations</h2><p>Go to the delivery operations dashboard.</p><span class="arrow">Open delivery operations <i class="fas fa-arrow-right" aria-hidden="true"></i></span></span></a>
            <a class="tool" href="pharmacy-orders.php"><span class="tool-icon"><i class="fas fa-boxes-stacked" aria-hidden="true"></i></span><span><h2>Pharmacy Orders</h2><p>Review pharmacy orders and packing work.</p><span class="arrow">Open pharmacy orders <i class="fas fa-arrow-right" aria-hidden="true"></i></span></span></a>
            <a class="tool" href="driver-dashboard.php"><span class="tool-icon"><i class="fas fa-route" aria-hidden="true"></i></span><span><h2>Driver Tracking</h2><p>Open the driver tracking workspace.</p><span class="arrow">Open driver tracking <i class="fas fa-arrow-right" aria-hidden="true"></i></span></span></a>
            <a class="tool" href="ambulance-acute-care.php"><span class="tool-icon"><i class="fas fa-truck-medical" aria-hidden="true"></i></span><span><h2>Ambulance Routing</h2><p>Go to the ambulance and acute care routing page.</p><span class="arrow">Open ambulance routing <i class="fas fa-arrow-right" aria-hidden="true"></i></span></span></a>
            <a class="tool" href="analytics-dashboard.php"><span class="tool-icon"><i class="fas fa-chart-line" aria-hidden="true"></i></span><span><h2>Analytics</h2><p>Open the operations analytics dashboard.</p><span class="arrow">Open analytics <i class="fas fa-arrow-right" aria-hidden="true"></i></span></span></a>
        </div>
        <p class="note">Use the page links above to open each module. Dashboard figures and actions remain on their respective pages.</p>
    </main>
</body>
</html>
