<?php
// Oculta el botón "Activar modo depuración" de la pantalla de error y audita cambios del modo debug.

if (!defined('_PS_VERSION_')) {
    exit;
}

if (is_file(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

class Modules_Debug_Notices extends Module
{
    const CFG_HIDE_BUTTON   = 'MODULES_DEBUG_NOTICES_HIDE_BTN';
    const CFG_NOTIFY_EMAIL  = 'MODULES_DEBUG_NOTICES_EMAIL';
    const CFG_NOTIFY_ENABLE = 'MODULES_DEBUG_NOTICES_NOTIFY';
    const CFG_LAST_STATE    = 'MODULES_DEBUG_NOTICES_LAST_STATE';

    // Constructor: metadatos y compatibilidad PS 8 y 9.
    public function __construct()
    {
        $this->name = 'modules_debug_notices';
        $this->tab = 'administration';
        $this->version = '1.0.0';
        $this->author = 'cartorse';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->is_configurable = true;

        parent::__construct();

        $this->displayName = $this->l('Modules Debug Notices');
        $this->description = $this->l('Oculta el botón de activar depuración en la pantalla de error y registra quién activa/desactiva el modo debug, con aviso por correo.');
        $this->ps_versions_compliancy = ['min' => '8.0.0', 'max' => '9.99.99'];
    }

    // Instala módulo, crea tabla de auditoría, registra hooks e inicializa la configuración vacía.
    public function install()
    {
        return parent::install()
            && $this->installDb()
            && Configuration::updateValue(self::CFG_HIDE_BUTTON, 0)
            && Configuration::updateValue(self::CFG_NOTIFY_ENABLE, 0)
            && Configuration::updateValue(self::CFG_NOTIFY_EMAIL, '')
            && Configuration::updateValue(self::CFG_LAST_STATE, (int) (defined('_PS_MODE_DEV_') && _PS_MODE_DEV_))
            && $this->registerHook('actionAdminControllerSetMedia')
            && $this->registerHook('displayBackOfficeHeader');
    }

    // Desinstala módulo, borra configuración y tabla.
    public function uninstall()
    {
        Configuration::deleteByName(self::CFG_HIDE_BUTTON);
        Configuration::deleteByName(self::CFG_NOTIFY_ENABLE);
        Configuration::deleteByName(self::CFG_NOTIFY_EMAIL);
        Configuration::deleteByName(self::CFG_LAST_STATE);

        return $this->uninstallDb() && parent::uninstall();
    }

    // Crea la tabla de log de cambios del modo debug.
    protected function installDb()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'modules_debug_notices_log` (
            `id_log` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_employee` INT UNSIGNED NOT NULL DEFAULT 0,
            `employee_email` VARCHAR(255) NOT NULL DEFAULT "",
            `action` ENUM("activate","deactivate") NOT NULL,
            `ip` VARCHAR(45) NOT NULL DEFAULT "",
            `date_add` DATETIME NOT NULL,
            PRIMARY KEY (`id_log`),
            KEY `idx_date` (`date_add`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;';

        return (bool) Db::getInstance()->execute($sql);
    }

    // Elimina la tabla de log.
    protected function uninstallDb()
    {
        return (bool) Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'modules_debug_notices_log`;');
    }

    // Inyecta CSS en el BackOffice para ocultar el botón "Activar modo depuración" si la opción está activa.
    public function hookActionAdminControllerSetMedia($params)
    {
        if (!(int) Configuration::get(self::CFG_HIDE_BUTTON)) {
            return;
        }
        $this->context->controller->addCSS($this->_path . 'views/css/hide-debug-btn.css', 'all');
    }

    // Fallback: inyecta CSS inline en <head> del BO y detecta cambios de estado del modo debug.
    public function hookDisplayBackOfficeHeader($params)
    {
        $this->detectAndLogStateChange();

        if (!(int) Configuration::get(self::CFG_HIDE_BUTTON)) {
            return '';
        }
        return '<style>form[action*="/errors/enable-debug-mode"]{display:none !important;}</style>';
    }

    // Compara estado actual del modo debug con el último conocido y registra el cambio si difiere.
    protected function detectAndLogStateChange()
    {
        $current = (int) (defined('_PS_MODE_DEV_') && _PS_MODE_DEV_);
        $last = (int) Configuration::get(self::CFG_LAST_STATE);

        if ($current === $last) {
            return;
        }

        $this->logDebugToggle($current ? 'activate' : 'deactivate');
        Configuration::updateValue(self::CFG_LAST_STATE, $current);
    }

    // Registra en BBDD un cambio del modo debug y notifica por correo.
    public function logDebugToggle($action)
    {
        $action = ($action === 'activate') ? 'activate' : 'deactivate';

        $employee = $this->context->employee;
        $idEmployee = ($employee && $employee->id) ? (int) $employee->id : 0;
        $email = ($employee && $employee->email) ? (string) $employee->email : '';
        $ip = Tools::getRemoteAddr();
        $date = date('Y-m-d H:i:s');

        Db::getInstance()->insert('modules_debug_notices_log', [
            'id_employee'    => (int) $idEmployee,
            'employee_email' => pSQL($email),
            'action'         => pSQL($action),
            'ip'             => pSQL($ip),
            'date_add'       => pSQL($date),
        ]);

        if ((int) Configuration::get(self::CFG_NOTIFY_ENABLE)) {
            $this->sendNotify($action, $idEmployee, $email, $ip, $date);
        }
    }

    // Envía correo de aviso al destinatario configurado con los datos del cambio.
    protected function sendNotify($action, $idEmployee, $email, $ip, $date)
    {
        $to = (string) Configuration::get(self::CFG_NOTIFY_EMAIL);
        if (!$to || !Validate::isEmail($to)) {
            return;
        }

        $shop = Configuration::get('PS_SHOP_NAME');
        $label = ($action === 'activate') ? 'ACTIVADO' : 'DESACTIVADO';
        $subject = '[' . $shop . '] Modo depuración ' . $label;
        $body = "Modo depuración {$label}\n\n"
              . "Fecha: {$date}\n"
              . "Empleado ID: {$idEmployee}\n"
              . "Empleado email: {$email}\n"
              . "IP: {$ip}\n"
              . "Tienda: {$shop}\n";

        @mail($to, $subject, $body, "From: no-reply@" . Tools::getShopDomain() . "\r\nContent-Type: text/plain; charset=UTF-8");
    }

    // Formulario de configuración: ocultar botón, activar notificaciones y email destinatario.
    public function getContent()
    {
        $output = '';
        if (Tools::isSubmit('submit' . $this->name)) {
            $hide = (int) Tools::getValue(self::CFG_HIDE_BUTTON);
            $notify = (int) Tools::getValue(self::CFG_NOTIFY_ENABLE);
            $email = trim((string) Tools::getValue(self::CFG_NOTIFY_EMAIL));

            if ($email !== '' && !Validate::isEmail($email)) {
                $output .= $this->displayError($this->l('Email destinatario no válido.'));
            } else {
                Configuration::updateValue(self::CFG_HIDE_BUTTON, $hide ? 1 : 0);
                Configuration::updateValue(self::CFG_NOTIFY_ENABLE, $notify ? 1 : 0);
                Configuration::updateValue(self::CFG_NOTIFY_EMAIL, $email);
                $output .= $this->displayConfirmation($this->l('Configuración guardada.'));
            }
        }

        return $output . $this->renderForm() . $this->renderLog();
    }

    // Renderiza tabla HTML con últimas 100 entradas del log de cambios del modo debug.
    protected function renderLog()
    {
        $rows = Db::getInstance()->executeS(
            'SELECT id_log, id_employee, employee_email, action, ip, date_add
             FROM `' . _DB_PREFIX_ . 'modules_debug_notices_log`
             ORDER BY date_add DESC, id_log DESC
             LIMIT 100'
        );

        $html = '<div class="panel" style="margin-top:20px;">';
        $html .= '<div class="panel-heading"><i class="icon-list"></i> ' . $this->l('Histórico de cambios del modo depuración (últimos 100)') . '</div>';
        $html .= '<div class="panel-body">';

        if (!$rows) {
            $html .= '<p>' . $this->l('Sin registros todavía.') . '</p>';
            $html .= '</div></div>';
            return $html;
        }

        $html .= '<table class="table" style="width:100%;">';
        $html .= '<thead><tr>'
              . '<th>' . $this->l('Fecha') . '</th>'
              . '<th>' . $this->l('Acción') . '</th>'
              . '<th>' . $this->l('Empleado ID') . '</th>'
              . '<th>' . $this->l('Email') . '</th>'
              . '<th>' . $this->l('IP') . '</th>'
              . '</tr></thead><tbody>';

        foreach ($rows as $r) {
            $isActivate = ($r['action'] === 'activate');
            $label = $isActivate ? $this->l('Activado') : $this->l('Desactivado');
            $badgeStyle = $isActivate
                ? 'background:#d9534f;color:#fff;'
                : 'background:#5cb85c;color:#fff;';

            $html .= '<tr>'
                  . '<td>' . htmlspecialchars((string) $r['date_add'], ENT_QUOTES, 'UTF-8') . '</td>'
                  . '<td><span style="padding:2px 8px;border-radius:3px;' . $badgeStyle . '">' . $label . '</span></td>'
                  . '<td>' . (int) $r['id_employee'] . '</td>'
                  . '<td>' . htmlspecialchars((string) $r['employee_email'], ENT_QUOTES, 'UTF-8') . '</td>'
                  . '<td>' . htmlspecialchars((string) $r['ip'], ENT_QUOTES, 'UTF-8') . '</td>'
                  . '</tr>';
        }

        $html .= '</tbody></table></div></div>';
        return $html;
    }

    // Construye el HelperForm con los campos de configuración.
    protected function renderForm()
    {
        $fields = [
            'form' => [
                'legend' => ['title' => $this->l('Ajustes'), 'icon' => 'icon-cogs'],
                'input' => [
                    [
                        'type' => 'switch',
                        'label' => $this->l('Ocultar botón "Activar modo depuración"'),
                        'name' => self::CFG_HIDE_BUTTON,
                        'is_bool' => true,
                        'desc' => $this->l('Oculta en el BackOffice el botón de activar modo depuración de la pantalla de error.'),
                        'values' => [
                            ['id' => 'hide_on',  'value' => 1, 'label' => $this->l('Sí')],
                            ['id' => 'hide_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'switch',
                        'label' => $this->l('Notificar por correo activaciones/desactivaciones'),
                        'name' => self::CFG_NOTIFY_ENABLE,
                        'is_bool' => true,
                        'desc' => $this->l('Envía correo al destinatario cuando se activa o desactiva el modo debug.'),
                        'values' => [
                            ['id' => 'notify_on',  'value' => 1, 'label' => $this->l('Sí')],
                            ['id' => 'notify_off', 'value' => 0, 'label' => $this->l('No')],
                        ],
                    ],
                    [
                        'type' => 'text',
                        'label' => $this->l('Email destinatario'),
                        'name' => self::CFG_NOTIFY_EMAIL,
                        'desc' => $this->l('Correo que recibirá los avisos.'),
                    ],
                ],
                'submit' => ['title' => $this->l('Guardar')],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submit' . $this->name;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->allow_employee_form_lang = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->fields_value = [
            self::CFG_HIDE_BUTTON   => (int) Configuration::get(self::CFG_HIDE_BUTTON),
            self::CFG_NOTIFY_ENABLE => (int) Configuration::get(self::CFG_NOTIFY_ENABLE),
            self::CFG_NOTIFY_EMAIL  => (string) Configuration::get(self::CFG_NOTIFY_EMAIL),
        ];

        return $helper->generateForm([['form' => $fields['form']]]);
    }
}
