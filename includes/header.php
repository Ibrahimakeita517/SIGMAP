<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SIGMAP-STOCK | ETASI</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css">
    <style>
        :root {
            --etasi-dark: #0f172a;
            --etasi-gold: #f59e0b;
            --etasi-sand: #d4a72c;
            --etasi-royal: #183A9A;
            --etasi-emerald: var(--etasi-sand);
            --etasi-rose: #f43f5e;
            --etasi-white: #ffffff;
            --etasi-bg: #f8fafc;
            --sidebar-width: 260px; /* Légèrement plus large pour plus de confort */
        }

        body {
            background-color: var(--etasi-bg);
            font-family: 'Inter', sans-serif;
            color: #334155;
            font-size: 0.85rem; /* Taille de base affinée */
            margin: 0;
            -webkit-font-smoothing: antialiased;
        }

        /* Sidebar Compact & Sleek */
        .sidebar {
            height: 100vh;
            background: #0f172a;
            background: rgba(15, 23, 42, 0.98);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            z-index: 1000;
            position: fixed;
            top: 0;
            left: 0;
            width: var(--sidebar-width);
            border-right: 1px solid rgba(255, 255, 255, 0.05);
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .sidebar-nav {
            flex: 1;
            overflow-y: auto;
            overflow-x: hidden;
            overscroll-behavior-y: contain;
            display: flex;
            flex-direction: column;
            min-height: 0;
            padding-bottom: 20px;
        }

        .navbar-brand-etasi {
            padding: 15px 10px; /* Plus compact */
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.05);
        }

        .navbar-brand-etasi .brand-name {
            color: var(--etasi-gold);
            font-weight: 900;
            font-size: 1.2rem; /* Plus petit */
            letter-spacing: 1px;
            margin-bottom: 0;
            line-height: 1;
            text-transform: uppercase;
        }

        .navbar-brand-etasi .brand-sub {
            color: #94a3b8;
            font-size: 0.5rem; /* Plus petit */
            text-transform: uppercase;
            letter-spacing: 1.5px;
            font-weight: 700;
            margin-top: 4px;
            display: block;
            opacity: 0.6;
        }

        .sidebar-header {
            padding: 10px 20px 5px 20px; /* Plus serré */
            color: #64748b;
            font-size: 0.55rem; /* Plus petit */
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .nav-link {
            color: #94a3b8;
            font-weight: 500;
            padding: 6px 15px; /* Beaucoup plus compact */
            margin: 1px 10px;
            border-radius: 6px;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            font-size: 0.7rem; /* Plus compact */
        }

        .nav-link i {
            font-size: 0.9rem; /* Icônes plus petites */
            margin-right: 10px;
        }

        .nav-link.text-danger {
            margin-top: 10px;
            margin-bottom: 20px;
        }

        .nav-link.text-danger:hover {
            background: rgba(239, 68, 68, 0.1);
        }

        /* Main Content Area */
        main {
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            min-height: 100vh;
        }

        .dashboard-container {
            width: 100%;
            padding: 30px;
            margin: 0;
        }

        /* Amélioration pour les très grands écrans */
        @media (min-width: 1600px) {
            .dashboard-container {
                padding: 40px 60px;
            }
            body {
                font-size: 0.95rem; /* On augmente légèrement la police sur les écrans géants */
            }
        }

        /* Card Designs Refined */
        .card {
            border: 1px solid #e2e8f0;
            border-radius: 12px; /* Arrondis moins extrêmes */
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
            transition: all 0.2s ease;
            background: white;
        }

        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05);
        }

        .btn {
            font-size: 0.8rem;
            padding: 7px 14px;
            border-radius: 8px;
            font-weight: 600;
        }

        .btn-etasi-dark {
            background-color: var(--etasi-dark);
            color: white;
            border: none;
        }

        .btn-etasi-dark:hover {
            background-color: #1e293b;
            color: white;
        }

        /* Titles scale */
        h1, .h1 { font-size: 1.5rem; }
        h2, .h2 { font-size: 1.3rem; }
        h3, .h3 { font-size: 1.1rem; }
        h4, .h4 { font-size: 1rem; }
        h5, .h5 { font-size: 0.9rem; }
        h6, .h6 { font-size: 0.8rem; }

        /* Scrollbar Fine */
        ::-webkit-scrollbar { width: 5px; height: 5px; }
        ::-webkit-scrollbar-track { background: #f8fafc; }
        ::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 10px; }
        ::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

        /* Sidebar Scrollbar Custom */
        .sidebar-nav {
            scrollbar-width: thin;
            scrollbar-color: rgba(255, 255, 255, 0.2) transparent;
        }
        .sidebar-nav::-webkit-scrollbar {
            width: 6px;
        }
        .sidebar-nav::-webkit-scrollbar-track {
            background: transparent;
        }
        .sidebar-nav::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.2);
            border-radius: 10px;
        }
        .sidebar-nav::-webkit-scrollbar-thumb:hover {
            background: rgba(255, 255, 255, 0.3);
        }

        /* DataTables Fine Tuning */
        .table { font-size: 0.8rem; }
        .table.datatable thead th {
            border-bottom: 1px solid #edf2f7;
            background: #f8fafc;
            color: #64748b;
            font-size: 0.65rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 10px;
        }

        /* Submenu Styling */
        .nav-item .collapse .nav-link {
            padding-left: 35px;
            font-size: 0.65rem;
            margin: 1px 10px 1px 20px;
            background: rgba(255, 255, 255, 0.03);
        }

        .nav-link[data-bs-toggle="collapse"] .chevron-icon {
            transition: transform 0.3s;
        }

        .nav-link[aria-expanded="true"] .chevron-icon {
            transform: rotate(180deg);
        }

        @media (max-width: 768px) {
            .sidebar { width: 100%; position: relative; min-height: auto; height: auto; }
            main { margin-left: 0; width: 100%; }
            .dashboard-container { padding: 15px; }
        }

        body .text-emerald,
        body .text-etasi-emerald,
        body .text-success,
        body .link-success {
            color: #8a6d1d !important;
        }

        body .bg-emerald,
        body .bg-etasi-emerald,
        body .bg-success,
        body .btn-emerald,
        body .btn-etasi-emerald,
        body .btn-success,
        body .text-bg-success {
            background-color: var(--etasi-sand) !important;
            border-color: #c49a28 !important;
            color: #422006 !important;
        }

        body .bg-emerald-subtle,
        body .bg-success-subtle,
        body .bg-etasi-emerald.bg-opacity-10,
        body .bg-emerald.bg-opacity-10,
        body .bg-success.bg-opacity-10,
        body .alert-success {
            background-color: #fef3c7 !important;
            border-color: #fcd34d !important;
            color: #78350f !important;
        }

        body .border-emerald,
        body .border-etasi-emerald,
        body .border-emerald-subtle,
        body .border-success,
        body .border-success-subtle {
            border-color: #eab308 !important;
        }

        body .btn-outline-success {
            color: #8a6d1d !important;
            border-color: #d4a72c !important;
        }

        body .btn-outline-success:hover {
            background-color: var(--etasi-sand) !important;
            color: #422006 !important;
        }

        body .table-success {
            --bs-table-bg: #fef3c7;
            --bs-table-color: #78350f;
            --bs-table-border-color: #fcd34d;
            --bs-table-striped-bg: #fef9e7;
            --bs-table-striped-color: #78350f;
            --bs-table-active-bg: #fde68a;
            --bs-table-active-color: #78350f;
            --bs-table-hover-bg: #fef3c7;
            --bs-table-hover-color: #78350f;
        }
    </style>
</head>
<body>
<div class="container-fluid p-0">
    <div class="d-flex flex-column flex-md-row">
        <!-- Sidebar ETASI -->
        <nav class="sidebar d-none d-md-flex">
            <div class="navbar-brand-etasi">
                <span class="brand-name">ETASI</span>
                <span class="brand-sub">Mining - Haulage - Drilling</span>
            </div>
            <div class="sidebar-nav mt-2">
                <ul class="nav flex-column">
                    <div class="sidebar-header">DOMAINE 1 — PILOTAGE</div>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'site_dashboard.php' ? 'active' : '' ?>" href="site_dashboard.php">
                            <i class="bi bi-grid-1x2-fill"></i> DASHBOARD SITE
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'locations.php' ? 'active' : '' ?>" href="locations.php">
                            <i class="bi bi-geo-alt-fill"></i> SITES & LOCATIONS
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'users.php' ? 'active' : '' ?>" href="users.php">
                            <i class="bi bi-person-badge-fill"></i> UTILISATEURS & RÔLES
                        </a>
                    </li>

                    <div class="sidebar-header">DOMAINE 2 — ÉQUIPEMENT</div>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'machines.php' ? 'active' : '' ?>" href="machines.php">
                            <i class="bi bi-truck-front-fill"></i> MACHINES & PARC
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'compteurs_saisie.php' ? 'active' : '' ?>" href="compteurs_saisie.php">
                            <i class="bi bi-speedometer"></i> SAISIE COMPTEURS
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= (basename($_SERVER['PHP_SELF']) == 'maintenance_ot.php' || basename($_SERVER['PHP_SELF']) == 'maintenance_ot_view.php') ? 'active' : '' ?>" href="maintenance_ot.php">
                            <i class="bi bi-tools"></i> ORDRES DE TRAVAIL
                        </a>
                    </li>


                    <div class="sidebar-header">DOMAINE 3 — LOGISTIQUE</div>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'stock.php' ? 'active' : '' ?>" href="stock.php">
                            <i class="bi bi-box-seam-fill"></i> GESTION DES STOCKS
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'stock_flux.php' ? 'active' : '' ?>" href="stock_flux.php">
                            <i class="bi bi-arrow-left-right"></i> HISTORIQUE DES FLUX
                        </a>
                    </li>

                    <div class="sidebar-header">DOMAINE 4 — FINANCE</div>
                    <li class="nav-item">
                        <a class="nav-link <?= in_array(basename($_SERVER['PHP_SELF']), ['budgets.php', 'engagements.php', 'depenses_reelles.php']) ? 'active' : '' ?>" href="budgets.php">
                            <i class="bi bi-wallet2"></i> BUDGETS & ENGAGEMENTS
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link <?= (in_array(basename($_SERVER['PHP_SELF']), ['achats.php', 'fournisseurs.php', 'achats_da_view.php'])) ? 'active' : '' ?>" href="achats.php">
                            <i class="bi bi-cart-fill"></i> GESTION ACHATS
                        </a>
                    </li>

                    <div class="sidebar-header">DOMAINE 6 — WORKFLOW</div>
                    <li class="nav-item">
                        <a class="nav-link <?= (in_array(basename($_SERVER['PHP_SELF']), ['workflow_config.php', 'workflow_steps.php'])) ? 'active' : '' ?>" href="workflow_config.php">
                            <i class="bi bi-diagram-3-fill"></i> CIRCUITS D'APPROBATION
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'workflow_validations.php' ? 'active' : '' ?>" href="workflow_validations.php">
                            <i class="bi bi-check-square-fill"></i> MES VALIDATIONS
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'workflow_history.php' ? 'active' : '' ?>" href="workflow_history.php">
                            <i class="bi bi-clock-history"></i> HISTORIQUE & AUDIT
                        </a>
                    </li>


                    <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'SUPERADMIN'): ?>
                    <div class="sidebar-header">ADMINISTRATION</div>
                    <li class="nav-item">
                        <a class="nav-link <?= basename($_SERVER['PHP_SELF']) == 'transfert.php' ? 'active' : '' ?> fw-bold" href="transfert.php">
                            <i class="bi bi-arrow-left-right"></i> TRANSFERTS INTER-SITES
                        </a>
                    </li>
                    <?php endif; ?>
                    <li class="nav-item mt-3">
                        <hr class="bg-light opacity-10">
                        <a class="nav-link text-danger" href="logout.php">
                            <i class="bi bi-box-arrow-right"></i> DÉCONNEXION
                        </a>
                    </li>
                </ul>
            </div>
        </nav>

        <main>
            <div class="dashboard-container">
