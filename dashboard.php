<?php include "php/inc/header.inc.php" ?>
<?php
// Verificar que l'usuari està logat
if (!is_created_session()) {
    header('Location: login.php');
    exit;
}

// Obtenir dades de l'usuari
$member_id = get_session_member_id();
$uf_id = get_session_value('uf_id');
$login_name = get_session_value('login');

// Obtenir nom de l'usuari
$member_name = '';
$last_order_date = '';
$current_balance = 0;
$balance_updated = '';
$next_torn_label = '';

try {
    $db = DBWrap::get_instance();

    // Nom de l'usuari
    $rs = $db->Execute('SELECT name FROM aixada_member WHERE id = :1q', $member_id);
    if ($row = $rs->fetch_assoc()) {
        $member_name = $row['name'];
    }

    // Data de l'última comanda
    $rs = $db->Execute('SELECT MAX(date_for_order) as last_order FROM aixada_order_item WHERE uf_id = :1q', $uf_id);
    if ($row = $rs->fetch_assoc()) {
        if ($row['last_order'] && $row['last_order'] != '0000-00-00') {
            $last_order_date = date('d/m/Y', strtotime($row['last_order']));
        }
    }

    // Current balance and timestamp of the latest account movement
    $account_id = $uf_id + 1000; // Per a les UF, account_id = uf_id + 1000
    $rs = $db->Execute('SELECT balance, ts FROM aixada_account WHERE account_id = :1q ORDER BY ts DESC LIMIT 1', $account_id);
    if ($row = $rs->fetch_assoc()) {
        $current_balance = $row['balance'];
        if (!empty($row['ts']) && $row['ts'] != '0000-00-00 00:00:00') {
            $balance_updated = date('d/m/Y', strtotime($row['ts']));
        }
    }

    DBWrap::get_instance()->free_next_results();
} catch (Exception $e) {
    // En cas d'error, continuar amb valors per defecte
}

// Proper repartiment (torn) d'aquesta UF — aïllat perquè la taula de torns
// pot no existir en un entorn on el mòdul encara no s'ha activat.
try {
    $db = DBWrap::get_instance();
    $rs = $db->Execute(
        "SELECT dataTorn FROM aixada_torns
         WHERE ufTorn = :1q AND task_type = 'repartiment' AND dataTorn >= CURDATE()
         ORDER BY dataTorn ASC LIMIT 1",
        $uf_id
    );
    if ($row = $rs->fetch_assoc()) {
        $dies = ['Diumenge', 'Dilluns', 'Dimarts', 'Dimecres', 'Dijous', 'Divendres', 'Dissabte'];
        $ts = strtotime($row['dataTorn']);
        $next_torn_label = $dies[(int)date('w', $ts)] . ' ' . date('d/m/Y', $ts);
    }
    DBWrap::get_instance()->free_next_results();
} catch (Exception $e) {
    // Mòdul de torns no actiu en aquest entorn; deixem el valor per defecte.
}

// Proper torn de neteja d'aquesta UF
$next_neteja_label = '';
try {
    $db = DBWrap::get_instance();
    $rs = $db->Execute(
        "SELECT dataTorn FROM aixada_torns
         WHERE ufTorn = :1q AND task_type = 'neteja' AND dataTorn >= CURDATE()
         ORDER BY dataTorn ASC LIMIT 1",
        $uf_id
    );
    if ($row = $rs->fetch_assoc()) {
        $mesos = ['', 'gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre'];
        $ts = strtotime($row['dataTorn']);
        $mes_nom = $mesos[(int)date('n', $ts)];
        $any     = date('Y', $ts);
        if ((int)date('j', $ts) <= 15) {
            $next_neteja_label = '1 - 15 ' . $mes_nom . ' ' . $any;
        } else {
            $next_neteja_label = '16 - ' . (int)date('t', $ts) . ' ' . $mes_nom . ' ' . $any;
        }
    }
    DBWrap::get_instance()->free_next_results();
} catch (Exception $e) {
    // Mòdul de torns no actiu en aquest entorn; deixem el valor per defecte.
}
?>
<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" xml:lang="<?= $language; ?>" lang="<?= $language; ?>">

<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />
    <title><?php echo $Text['global_title']; ?> - Tauler Personal</title>

    <link rel="stylesheet" type="text/css" media="screen" href="css/aixada_main.css" />
    <link rel="stylesheet" type="text/css" media="screen" href="css/ui-themes/<?= $default_theme; ?>/jqueryui.css" />
    <?= aixada_custom_css() ?>

    <script type="text/javascript" src="js/jquery/jquery.js"></script>
    <script type="text/javascript" src="js/jqueryui/jqueryui.js"></script>
    <?php echo aixada_js_src(false); ?>

    <script type="text/javascript">
        console.log('=== DASHBOARD DEBUG ===');
        console.log('Dashboard page loaded');
        console.log('User logged in successfully');

        function toggleSection(sectionId) {
            console.log('Toggling section:', sectionId);
            var section = document.getElementById(sectionId);
            if (section.style.display === 'none') {
                section.style.display = 'block';
            } else {
                section.style.display = 'none';
            }
        }

        function placeBalanceNote(btn, note) {
            var pad = 8;
            var rect = btn.getBoundingClientRect();
            var width = Math.min(260, window.innerWidth - pad * 2);
            note.style.width = width + 'px';
            var left = rect.left + (rect.width / 2) - (width / 2);
            if (left < pad) left = pad;
            if (left + width > window.innerWidth - pad) left = window.innerWidth - pad - width;
            var top = rect.bottom + 6;
            note.style.left = left + 'px';
            note.style.top = top + 'px';
            var height = note.offsetHeight;
            if (top + height > window.innerHeight - pad) {
                note.style.top = Math.max(pad, rect.top - 6 - height) + 'px';
            }
        }

        function setBalanceNoteOpen(open) {
            var btn = document.getElementById('balance-updated-btn');
            var note = document.getElementById('balance-note');
            if (!btn || !note) return;
            if (open) {
                note.removeAttribute('hidden');
                btn.setAttribute('aria-expanded', 'true');
                placeBalanceNote(btn, note);
            } else {
                note.setAttribute('hidden', '');
                btn.setAttribute('aria-expanded', 'false');
            }
        }

        document.addEventListener('click', function (e) {
            var btn = document.getElementById('balance-updated-btn');
            var note = document.getElementById('balance-note');
            if (!btn || !note) return;
            if (btn.contains(e.target)) {
                setBalanceNoteOpen(note.hasAttribute('hidden'));
                return;
            }
            if (!note.hasAttribute('hidden') && !note.contains(e.target)) {
                setBalanceNoteOpen(false);
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') setBalanceNoteOpen(false);
        });

        window.addEventListener('resize', function () {
            var btn = document.getElementById('balance-updated-btn');
            var note = document.getElementById('balance-note');
            if (btn && note && !note.hasAttribute('hidden')) placeBalanceNote(btn, note);
        });
        window.addEventListener('scroll', function () {
            var btn = document.getElementById('balance-updated-btn');
            var note = document.getElementById('balance-note');
            if (btn && note && !note.hasAttribute('hidden')) placeBalanceNote(btn, note);
        }, true);
    </script>

    <style>
        /* Botó "Torna a la versió mòbil": separat de la capçalera fixa perquè no quedi tapat */
        .back-to-app-bar { padding: 44px 16px 0; }
        .back-to-app-btn {
            display: inline-flex; align-items: center; gap: 6px;
            background: #4a5f6f; color: #fff; text-decoration: none;
            padding: 9px 16px; border-radius: 8px;
            font-size: 0.95rem; font-weight: 600;
            -webkit-tap-highlight-color: transparent;
        }
        .back-to-app-btn:active { opacity: 0.8; }

        /* Les 4 caixes de la capçalera SEMPRE en una sola línia (es fan més petites si cal) */
        .user-info-grid {
            grid-template-columns: repeat(4, 1fr) !important;
            gap: 10px !important;
        }
        .info-card .balance-updated {
            margin: 4px 0 0;
            font-size: 0.68rem;
            line-height: 1.2;
            font-weight: 400;
            color: #9ca3af;
        }
        .balance-updated-btn {
            appearance: none;
            background: none;
            border: 0;
            padding: 1px 0;
            margin: 0;
            font: inherit;
            color: inherit;
            cursor: pointer;
            text-decoration: underline dotted;
            text-underline-offset: 2px;
        }
        .balance-note {
            position: fixed;
            z-index: 50;
            box-sizing: border-box;
            padding: 8px 10px;
            background: #fff;
            color: #4b5563;
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.12);
            font-size: 0.78rem;
            line-height: 1.4;
            font-weight: 400;
            text-align: left;
        }
        .balance-note[hidden] { display: none !important; }
        /* En pantalles petites, encongim text i marges perquè les 4 hi càpiguen */
        @media (max-width: 768px) {
            .user-info-grid { gap: 6px !important; }
            .info-card { padding: 8px 4px !important; }
            .info-card h3 { font-size: 0.6rem !important; letter-spacing: 0 !important; }
            .info-card .info-value { font-size: 0.95rem !important; }
            .info-card a { font-size: 0.58rem !important; }
            .info-card .balance-updated { font-size: 0.52rem !important; }
        }
        @media (max-width: 480px) {
            .user-info-grid { gap: 4px !important; }
            .info-card { padding: 6px 2px !important; }
            .info-card h3 { font-size: 0.5rem !important; }
            .info-card .info-value { font-size: 0.78rem !important; }
            .info-card a { font-size: 0.5rem !important; }
            .info-card .balance-updated { font-size: 0.45rem !important; }
        }
    </style>
</head>

<body>

    <!-- Capçalera personalitzada -->
    <header class="login-header">
        <div class="logo">
            <img src="<?php echo get_coop_logo(); ?>" alt="<?php echo get_config('coop_name', 'Aixada'); ?>" style="height: 50px; width: auto;">
        </div>

        <nav class="nav-links">
            <ul>
                <li><a href="https://lavinagreta.org">INICI</a></li>
                <li class="has-submenu">
                    <a href="https://lavinagreta.org/activitats">ACTIVITATS</a>
                    <ul class="submenu">
                        <li><a href="https://lavinagreta.org/carnaval">Carnaval</a></li>
                        <li><a href="https://lavinagreta.org/dprofit">Dinar de Profit</a></li>
                        <li><a href="https://docsforaction.actiu.info/">Docs for Action</a></li>
                    </ul>
                </li>
                <li><a href="https://lavinagreta.org/contacta">CONTACTA</a></li>
                <li class="active"><a href="https://lavinagreta.org/aixada/">INTRANET</a></li>
            </ul>
        </nav>
    </header>

    <div id="wrap" style="margin-top: 70px;">

        <?php
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        if (preg_match('/Mobile|Android|iPhone|iPad|iPod|Windows Phone/i', $ua)):
        ?>
        <!-- Tornar a l'app (només en dispositius mòbils) -->
        <div class="back-to-app-bar">
            <a href="mobile/index.php?force_mobile=1" class="back-to-app-btn">&#8249; Torna a la versi&oacute; m&ograve;bil</a>
        </div>
        <?php endif; ?>

        <!-- Missatge personalitzat -->
        <div class="dashboard-welcome">
            <h1>Hola, <?php echo htmlspecialchars($member_name); ?>!</h1>
            <div class="user-info-grid">
                <div class="info-card">
                    <h3>Unitat Familiar</h3>
                    <p class="info-value"><?php echo $uf_id; ?></p>
                </div>
                <div class="info-card">
                    <h3>Saldo Actual</h3>
                    <p class="info-value"><?php echo number_format($current_balance, 2); ?> €</p>
                    <?php if ($balance_updated): ?>
                    <p class="balance-updated">
                        <button type="button" id="balance-updated-btn" class="balance-updated-btn" aria-expanded="false" aria-controls="balance-note">Actualitzat <?php echo htmlspecialchars($balance_updated); ?></button>
                        <span id="balance-note" class="balance-note" role="tooltip" hidden>El procés de comptes és sobretot manual: el fan persones de la cooperativa mes a mes. Per això el saldo no sempre està actualitzat. Que no ho estigui no vol dir que no puguis fer comanda.</span>
                    </p>
                    <?php endif; ?>
                </div>
                <div class="info-card">
                    <h3>Proper <strong>repartiment</strong></h3>
                    <p class="info-value"><?php echo $next_torn_label ?: 'Cap assignat'; ?></p>
                    <a href="torns.php" style="display:inline-block; margin-top:6px; font-size:0.72rem; color:#6b7280; text-decoration:underline;">Ves al torn</a>
                </div>
                <div class="info-card">
                    <h3>Proper torn de <strong>neteja</strong></h3>
                    <p class="info-value"><?php echo $next_neteja_label ?: 'Cap assignat'; ?></p>
                    <a href="torns.php" style="display:inline-block; margin-top:6px; font-size:0.72rem; color:#6b7280; text-decoration:underline;">Ves al torn</a>
                </div>
            </div>
        </div>

        <!-- Contingut principal en dues columnes -->
        <div class="dashboard-content">
            <!-- Columna esquerra -->
            <div class="dashboard-left">

                <!-- Aixada -->
                <div class="dashboard-section aixada">
                    <h2>Aixada (gestor de comandes)</h2>
                    <p>Fes clic a la següent imatge per accedir a l'<a href="aixada_main.php" class="dashboard-link">Aixada</a></p>
                    <div class="dashboard-icon">
                        <a href="aixada_main.php">
                            <img src="img/logo-aixada.png" alt="Aixada" style="width: 120px; height: 120px; border-radius: 50%; object-fit: cover;">
                        </a>
                    </div>
                    <p style="margin-top: 12px; font-size: 0.9rem; color: #6b7280; text-align: center;">
                        Tens dubtes sobre com funciona l'Aixada?
                    </p>
                    <p style="margin-top: 4px; font-size: 0.9rem; text-align: center;">
                    <a href="https://lavinagreta.org/tutorials-programari-laixada/" class="dashboard-link" target="_blank" rel="noopener noreferrer">Mira els tutorials</a>
                    </p>
                    <p style="margin-top: 12px; font-size: 0.9rem; color: #6b7280; text-align: center;">
                        T'has trobat algun error o vols millorar l'Aixada?
                    </p>
                    <p style="margin-top: 4px; font-size: 0.9rem; text-align: center;">
                        <a href="https://tally.so/r/LZdLA1" target="_blank" class="dashboard-link">Proposa una millora</a>
                    </p>
                </div>

                <!-- Dades de l'associació -->
                <div class="dashboard-section dades">
                    <h2>Dades de l'associació</h2>

                    <p><strong>Dades fiscals</strong> <span class="toggle-link" onclick="toggleSection('fiscal')">[mostrar/amagar]</span></p>
                    <div id="fiscal" class="fiscal-info" style="display: none;">
                        <p>Associació de Consum Responsable La Vinagreta</p>
                        <p>C/ de l'Ametller, 3, baixos</p>
                        <p>08800 Vilanova i la Geltrú</p>
                        <p>NIF G-65713471</p>
                    </div>

                    <p style="margin-top: 15px;"><strong>Dades bancàries</strong> <span class="toggle-link" onclick="toggleSection('bank')">[mostrar/amagar]</span></p>
                    <div id="bank" class="bank-info" style="display: none;">
                        <p><strong>CC:</strong> ES86 1491 0001 2720 2990 2422</p>
                        <p><strong>Entitat:</strong> Triodos Bank</p>
                        <p><strong>Titular:</strong> ASSOCIACIÓ DE CONSUM RESPONSABLE LA VINAGRETA</p>
                    </div>

                    <div style="margin-top: 15px;">
                        <p><strong>Documentació:</strong></p>
                        <p><a href="http://lavinagreta.org/wp-content/uploads/2025/10/ESTATUTS_2.0-La-Vinagreta.pdf" class="dashboard-link" target="_blank">Estatuts de la Vinagreta</a></p>
                        <p><a href="https://lavinagreta.org/tutorial-renovar-junta/" class="dashboard-link" target="_blank">Tutorial per renovar la Junta</a></p>
                        <p><a href="https://lavinagreta.org/tutorial-altes-i-baixes/" class="dashboard-link" target="_blank">Tutorial d'altes i baixes</a></p>

                    </div>
                </div>

                <!-- Llista de distribució -->
                <div class="dashboard-section distribucio">
                    <h2>Llista de distribució</h2>
                    <p>Allotjada a: <a href="https://lists.riseup.net/" class="dashboard-link" target="_blank">https://lists.riseup.net/</a></p>
                    <p>Email: <a href="mailto:lavinagreta@lists.riseup.net" class="dashboard-link">lavinagreta@lists.riseup.net</a></p>
                </div>

            </div>

            <!-- Columna central -->
            <div class="dashboard-center">

                <!-- Responsables de comanda -->
                <div class="dashboard-section responsables">
                    <h2>Responsables de comanda</h2>
                    <div class="button-group">
                        <a href="llistat_responsables.php" target="_blank" class="dashboard-button">RESPONSABLES DE COMANDA</a>
                    </div>
                </div>

                <!-- Info de proveïdores -->
                <div class="dashboard-section proveidores">
                    <h2>Info de proveïdores</h2>
                    <div class="button-group">
                        <a href="llistat_proveidors.php" target="_blank" class="dashboard-button">INFO DE PROVEÏDORES</a>
                    </div>
                </div>

                <!-- Actes de les assemblees -->
                <div class="dashboard-section actes">
                    <h2>Actes de les assemblees</h2>
                    <div>
                        <p><strong>Assemblees 2026:</strong></p>
                        <p>
                            <a href="https://lavinagreta.org/acta-marc-2026" class="dashboard-link" target="_blank">MARÇ</a> –
                            <a href="https://lavinagreta.org/acta-maig-2026" class="dashboard-link" target="_blank">MAIG</a> –
                            <a href="https://lavinagreta.org/acta-juliol-2026" class="dashboard-link" target="_blank">JULIOL</a> –
                            <a href="https://lavinagreta.org/acta-novembre-2026/" class="dashboard-link" target="_blank">NOVEMBRE</a>
                        </p>
                    </div>
                    <br>
                    <div>
                        <p><strong>Assemblees 2025:</strong></p>
                        <p>
                            <a href="https://lavinagreta.org/acta-gener-2025" class="dashboard-link" target="_blank">GENER</a> –
                            <a href="https://lavinagreta.org/acta-marc-2025" class="dashboard-link" target="_blank">MARÇ</a> –
                            <a href="https://lavinagreta.org/acta-maig-2025" class="dashboard-link" target="_blank">MAIG</a> –
                            <a href="https://lavinagreta.org/acta-octubre-2025" class="dashboard-link" target="_blank">OCTUBRE</a> –
                            <a href="https://lavinagreta.org/acta-desembre-2025/" class="dashboard-link" target="_blank">DESEMBRE</a>
                        </p>
                    </div>
                    <div style="margin-top: 15px;">
                        <p><a href="https://lavinagreta.org/assemblees-anteriors" class="dashboard-link" target="_blank">Veure totes les assemblees</a></p>
                    </div>
                </div>

            </div>

            <!-- Columna dreta -->
            <div class="dashboard-right">

                <!-- Calendari de la Vinagreta -->
                <div class="dashboard-section calendari">
                    <h2>Calendari Vinagreta</h2>
                    <div class="button-group">
                        <a href="https://nextcloud.pangea.org/apps/calendar/p/feppNnS42MaBzapB" target="_blank" rel="noopener noreferrer" class="dashboard-button">OBRE EL CALENDARI</a>
                    </div>
                </div>

                <!-- Llistats de famílies -->
                <div class="dashboard-section contactes">
                    <h2>Llistats d'unitats familiars</h2>
                    <div class="button-group">
                        <a href="llistat_families.php" class="dashboard-button">SIMPLE</a>
                        <a href="llistat_contactes.php" class="dashboard-button">AMB CONTACTES</a>
                    </div>
                </div>

                <!-- Reserva de local -->
                <div class="dashboard-section reserva">
                    <h2>Reserva de local</h2>
                    <div class="button-group">
                        <a href="https://docs.google.com/forms/d/e/1FAIpQLScWNb51Wsw3lwbuhqFWqC8vwduLrSgUf3ePsub34ueQF_Qv4g/viewform" target="_blank" class="dashboard-button">RESERVA LOCAL</a>
                    </div>
                </div>

            </div>
        </div>

    </div>

</body>

</html>