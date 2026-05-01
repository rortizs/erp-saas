<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Notificaciones de Seguridad
    |--------------------------------------------------------------------------
    |
    | Configuración para el sistema de notificaciones de seguridad automático.
    |
    */

    'notifications' => [
        'enabled' => env('SECURITY_NOTIFICATIONS_ENABLED', true),
        
        // Canales habilitados
        'channels' => [
            'mail' => env('SECURITY_MAIL_NOTIFICATIONS', true),
            'slack' => env('SECURITY_SLACK_NOTIFICATIONS', true),
            'database' => env('SECURITY_DATABASE_NOTIFICATIONS', true),
        ],
        
        // URL del webhook de Slack
        'slack_webhook_url' => env('SECURITY_SLACK_WEBHOOK_URL'),
        
        // Administradores que recibirán notificaciones
        'admin_emails' => [
            env('SECURITY_ADMIN_EMAIL_1', 'admin@example.com'),
            env('SECURITY_ADMIN_EMAIL_2', 'security@example.com'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Umbrales de Alerta
    |--------------------------------------------------------------------------
    |
    | Configuración de umbrales para disparar alertas de seguridad.
    |
    */

    'thresholds' => [
        // Intentos fallidos
        'failed_attempts_per_minute' => env('SECURITY_FAILED_ATTEMPTS_PER_MINUTE', 5),
        'failed_attempts_per_hour' => env('SECURITY_FAILED_ATTEMPTS_PER_HOUR', 15),
        'failed_attempts_per_day' => env('SECURITY_FAILED_ATTEMPTS_PER_DAY', 50),
        
        // Acceso desde múltiples IPs
        'different_ips_per_hour' => env('SECURITY_DIFFERENT_IPS_PER_HOUR', 3),
        'different_ips_per_day' => env('SECURITY_DIFFERENT_IPS_PER_DAY', 10),
        
        // Rate limiting
        'rate_limit_threshold' => env('SECURITY_RATE_LIMIT_THRESHOLD', 10),
        'rate_limit_window_minutes' => env('SECURITY_RATE_LIMIT_WINDOW', 15),
        
        // Severidad crítica
        'critical_severity_threshold' => env('SECURITY_CRITICAL_THRESHOLD', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Patrones Sospechosos
    |--------------------------------------------------------------------------
    |
    | Patrones que se consideran sospechosos y pueden disparar alertas.
    |
    */

    'suspicious_patterns' => [
        // Inyección SQL
        'sql_injection' => [
            'select', 'union', 'drop', 'insert', 'update', 'delete',
            'information_schema', 'sys.', 'mysql.', '--', '/*', '*/',
            'concat', 'char', 'ascii', 'substring', 'waitfor'
        ],
        
        // Path Traversal
        'path_traversal' => [
            '../', '..\\', '/etc/', '/var/', '/proc/', '/sys/',
            'c:\\windows', 'c:\\users', '%2e%2e', '%2f', '%5c'
        ],
        
        // XSS
        'xss_patterns' => [
            '<script', '</script>', 'javascript:', 'onerror=', 'onload=',
            'onclick=', 'onmouseover=', 'eval(', 'document.cookie',
            'window.location', 'alert('
        ],
        
        // Command Injection
        'command_injection' => [
            ';', '|', '&&', '||', '`', '$(',
            'cat ', 'ls ', 'dir ', 'type ', 'echo ',
            'whoami', 'id', 'uname', 'ps ', 'netstat'
        ],
        
        // File Inclusion
        'file_inclusion' => [
            'file://', 'php://', 'data://', 'expect://',
            'zip://', 'phar://', '/proc/self/environ'
        ]
    ],

    /*
    |--------------------------------------------------------------------------
    | IPs Maliciosas Conocidas
    |--------------------------------------------------------------------------
    |
    | Lista de IPs conocidas como maliciosas o sospechosas.
    |
    */

    'malicious_ips' => [
        // Agregar IPs maliciosas conocidas
        // '192.168.1.100',
        // '10.0.0.50',
    ],

    /*
    |--------------------------------------------------------------------------
    | User Agents Sospechosos
    |--------------------------------------------------------------------------
    |
    | User agents que se consideran sospechosos.
    |
    */

    'suspicious_user_agents' => [
        'sqlmap', 'nikto', 'burp', 'nessus', 'openvas', 'nmap',
        'masscan', 'zap', 'w3af', 'acunetix', 'appscan',
        'curl', 'wget', 'python-requests', 'go-http-client'
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de Cooldown
    |--------------------------------------------------------------------------
    |
    | Tiempos de cooldown para evitar spam de notificaciones.
    |
    */

    'cooldown' => [
        'severity_1' => env('SECURITY_COOLDOWN_SEVERITY_1', 60), // minutos
        'severity_2' => env('SECURITY_COOLDOWN_SEVERITY_2', 30), // minutos
        'severity_3' => env('SECURITY_COOLDOWN_SEVERITY_3', 15), // minutos
        'severity_4' => env('SECURITY_COOLDOWN_SEVERITY_4', 5),  // minutos
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de Rate Limiting
    |--------------------------------------------------------------------------
    |
    | Configuración para el rate limiting por IP y usuario.
    |
    */

    'rate_limiting' => [
        'enabled' => env('SECURITY_RATE_LIMITING_ENABLED', true),
        
        // Límites por IP
        'per_ip' => [
            'requests_per_minute' => env('SECURITY_IP_REQUESTS_PER_MINUTE', 60),
            'requests_per_hour' => env('SECURITY_IP_REQUESTS_PER_HOUR', 1000),
        ],
        
        // Límites por usuario
        'per_user' => [
            'requests_per_minute' => env('SECURITY_USER_REQUESTS_PER_MINUTE', 120),
            'requests_per_hour' => env('SECURITY_USER_REQUESTS_PER_HOUR', 2000),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de Logs
    |--------------------------------------------------------------------------
    |
    | Configuración para el sistema de logs de seguridad.
    |
    */

    'logging' => [
        'enabled' => env('SECURITY_LOGGING_ENABLED', true),
        'level' => env('SECURITY_LOG_LEVEL', 'info'), // debug, info, warning, error
        'retention_days' => env('SECURITY_LOG_RETENTION_DAYS', 90),
        
        // Logs detallados para ciertos eventos
        'detailed_logging' => [
            'failed_logins' => env('SECURITY_LOG_FAILED_LOGINS', true),
            'access_denied' => env('SECURITY_LOG_ACCESS_DENIED', true),
            'suspicious_activity' => env('SECURITY_LOG_SUSPICIOUS_ACTIVITY', true),
            'rate_limiting' => env('SECURITY_LOG_RATE_LIMITING', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de Bloqueo Automático
    |--------------------------------------------------------------------------
    |
    | Configuración para bloqueo automático de IPs y usuarios.
    |
    */

    'auto_blocking' => [
        'enabled' => env('SECURITY_AUTO_BLOCKING_ENABLED', false),
        
        // Bloqueo por IP
        'ip_blocking' => [
            'enabled' => env('SECURITY_IP_BLOCKING_ENABLED', false),
            'threshold' => env('SECURITY_IP_BLOCK_THRESHOLD', 20),
            'duration_minutes' => env('SECURITY_IP_BLOCK_DURATION', 60),
        ],
        
        // Bloqueo por usuario
        'user_blocking' => [
            'enabled' => env('SECURITY_USER_BLOCKING_ENABLED', false),
            'threshold' => env('SECURITY_USER_BLOCK_THRESHOLD', 10),
            'duration_minutes' => env('SECURITY_USER_BLOCK_DURATION', 30),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de Geolocalización
    |--------------------------------------------------------------------------
    |
    | Configuración para detectar acceso desde ubicaciones inusuales.
    |
    */

    'geolocation' => [
        'enabled' => env('SECURITY_GEOLOCATION_ENABLED', false),
        'api_key' => env('SECURITY_GEOLOCATION_API_KEY'),
        'service' => env('SECURITY_GEOLOCATION_SERVICE', 'ipapi'), // ipapi, maxmind, etc.
        
        // Países permitidos (vacío = todos permitidos)
        'allowed_countries' => [
            // 'GT', 'US', 'MX', 'ES'
        ],
        
        // Países bloqueados
        'blocked_countries' => [
            // 'CN', 'RU', 'KP'
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Configuración de Métricas
    |--------------------------------------------------------------------------
    |
    | Configuración para recolección de métricas de seguridad.
    |
    */

    'metrics' => [
        'enabled' => env('SECURITY_METRICS_ENABLED', true),
        'retention_days' => env('SECURITY_METRICS_RETENTION', 365),
        
        // Métricas a recolectar
        'collect' => [
            'failed_attempts' => true,
            'successful_logins' => true,
            'blocked_requests' => true,
            'suspicious_activity' => true,
            'performance_metrics' => true,
        ],
    ],
];