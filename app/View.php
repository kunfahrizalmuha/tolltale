<?php
// Page rendering: one layout, one view file per page.

class View
{
    /** The page being rendered, so panel guides can be looked up per page. */
    public static $page = '';

    public static function page($view, $data, $meta)
    {
        $title = isset($meta['title']) ? $meta['title'] : 'Tolltale';
        $desc = isset($meta['description']) ? $meta['description'] : 'What a Solana trade really costs, before and after you click.';
        $page = isset($meta['page']) ? $meta['page'] : $view;
        self::$page = $page;
        $noindex = !empty($meta['noindex']);
        $path = (string) parse_url(isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
        $base = tt_base();
        if ($base !== '' && strpos($path, $base) === 0) {
            $path = substr($path, strlen($base));
        }
        $canonical = tt_abs_url($path === '' ? '/' : $path);
        $ogImage = tt_abs_url(isset($meta['ogImage']) ? $meta['ogImage'] : '/assets/img/og.png');
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-cache');
        extract($data);
        ob_start();
        include __DIR__ . '/views/' . $view . '.php';
        $content = ob_get_clean();
        include __DIR__ . '/views/layout.php';
        exit;
    }

    /** Short address: first 4 and last 4 characters. */
    public static function short($a)
    {
        return substr($a, 0, 4) . '...' . substr($a, -4);
    }

    public static function icon($name, $cls = '')
    {
        $paths = array(
            'menu' => '<path d="M4 7h16M4 12h16M4 17h16"/>',
            'next' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
            'board' => '<path d="M4 5h16M4 12h16M4 19h16"/><path d="M9 5v14M15 5v14"/>',
            'wallet' => '<path d="M3 7.5A2.5 2.5 0 0 1 5.5 5H18v4"/><rect x="3" y="7" width="18" height="12" rx="2"/><path d="M16 13h2"/>',
            'funding' => '<path d="M5 19 19 5"/><circle cx="7" cy="7" r="2.5"/><circle cx="17" cy="17" r="2.5"/>',
            'stocks' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
            'method' => '<path d="M5 4h10l4 4v12H5z"/><path d="M15 4v4h4M8 12h8M8 16h6"/>',
            'search' => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
            'sun' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
            'moon' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
            'copy' => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a1 1 0 0 1 1-1h9"/>',
            'external' => '<path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/>',
            'close' => '<path d="M6 6l12 12M18 6 6 18"/>',
            'pass' => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
            'watch' => '<path d="M12 4 2.5 20h19z"/><path d="M12 10v4.5M12 17.5v.01"/>',
            'fail' => '<circle cx="12" cy="12" r="9"/><path d="m9 9 6 6M15 9l-6 6"/>',
            'info' => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8v.01"/>',
            'user' => '<circle cx="12" cy="8" r="4"/><path d="M4.5 20.5c.8-3.9 3.9-6.2 7.5-6.2s6.7 2.3 7.5 6.2"/>',
            'bell' => '<path d="M6 16V11a6 6 0 1 1 12 0v5l1.5 2h-15z"/><path d="M10 20a2 2 0 0 0 4 0"/>',
            'share' => '<path d="M12 3v12M7 8l5-5 5 5"/><path d="M5 13v6a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-6"/>',
            'journal' => '<path d="M6 3h11a2 2 0 0 1 2 2v16l-3-2-3 2-3-2-3 2-3-2V5a2 2 0 0 1 2-2z" transform="translate(-1 0)"/><path d="M9 8h6M9 12h6"/>',
            'toll' => '<path d="M5 3h14v18l-2.3-1.6L14.3 21 12 19.4 9.7 21l-2.4-1.6L5 21z"/><path d="M9 8h6M9 12h6M9 15.5h3"/>',
            'exit' => '<path d="M14 4h5v16h-5"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
            'shield' => '<path d="M12 3l7.5 3v5.5c0 4.6-3.2 8.3-7.5 9.5-4.3-1.2-7.5-4.9-7.5-9.5V6z"/><path d="m9 12 2.2 2.2L15.5 10"/>',
            'bot' => '<rect x="5" y="8" width="14" height="11" rx="2.5"/><path d="M12 4v4M9 13v.01M15 13v.01M9.5 16.5h5"/>',
            'send' => '<path d="M21 3 3 10.5l6.5 2.5L12 20z"/><path d="M9.5 13 21 3"/>',
            'pulse' => '<path d="M3 12h4l2.5-6 5 12 2.5-6H21"/>',
            'swap' => '<path d="M4 8h14l-3.5-3.5M20 16H6l3.5 3.5"/>',
            'pool' => '<path d="M3 15c2 0 2-1.5 4.5-1.5S10 15 12 15s2.5-1.5 4.5-1.5S19 15 21 15"/><path d="M3 19c2 0 2-1.5 4.5-1.5S10 19 12 19s2.5-1.5 4.5-1.5S19 19 21 19"/><path d="M8 11V5h8v6"/>',
            'unwind' => '<path d="M4 6h16M4 12h11M4 18h6"/><path d="m17 15 3 3-3 3"/>',
            'sizer' => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01M8.5 15h.01M12 15h.01M15.5 15h.01M8.5 18.5h7"/>',
            'api' => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4M13.5 5l-3 14"/>',
            'plug' => '<path d="M9 3v5M15 3v5M6.5 8h11v3.5a5.5 5.5 0 0 1-11 0z"/><path d="M12 17v4"/>',
            'terminal' => '<rect x="3" y="4.5" width="18" height="15" rx="2"/><path d="m7 9.5 3 2.5-3 2.5M12.5 15h4.5"/>',
            'zap' => '<path d="M13 2.5 4.5 13.5h6.5L10 21.5l8.5-11H12z"/>',
            'palette' => '<path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.6-.9 1.6-1.7 0-1.6-1.2-1.8-1.2-3.1 0-1 .8-1.7 1.8-1.7H17a4 4 0 0 0 4-4C21 6.4 17 3 12 3z"/><path d="M7.5 11.5h.01M10 7.5h.01M14.5 7.5h.01"/>',
            'download' => '<path d="M12 4v11M7 10.5l5 5 5-5M5 20h14"/>',
            'chev' => '<path d="m6 9 6 6 6-6"/>',
            'gold' => '<path d="M3 18h18l-3-6H6z"/><path d="M7.5 12 9.5 7h5l2 5"/>',
        );
        $p = isset($paths[$name]) ? $paths[$name] : '';
        return '<svg class="ic ' . h($cls) . '" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $p . '</svg>';
    }

    /** A collapsible explanation: the summary line stays visible, the detail is one click away. */
    public static function info($title, $bodyHtml, $icon = 'info')
    {
        return '<details class="info"><summary>' . self::icon($icon) . h($title) . self::icon('chev', 'chev') . '</summary><div class="info-body">' . $bodyHtml . '</div></details>';
    }

    /** A panel heading with its icon. */
    public static function h2($id, $icon, $text)
    {
        $g = Guides::find(self::$page, $id);
        return '<h2 id="' . h($id) . '">' . self::icon($icon) . '<span>' . $text . '</span>' . ($g ? Guides::button($g) : '') . '</h2>';
    }

    /** The gate-arm mark: a post and a striped barrier arm. */
    public static function mark()
    {
        return '<svg class="mark" viewBox="0 0 32 32" width="26" height="26" aria-hidden="true" focusable="false"><rect x="4" y="6" width="5" height="22" rx="1.2" fill="currentColor"/><g class="mark-arm"><rect x="9" y="9" width="20" height="5" rx="1.2" fill="#f6c330"/><path d="M13 9h3.2l-3 5H10zM20 9h3.2l-3 5H17zM27 9h2v1.6L27.3 14H24z" fill="#1b1713"/></g></svg>';
    }
}
