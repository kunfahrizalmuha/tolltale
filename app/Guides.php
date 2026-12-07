<?php
// Plain-language guides: one per panel (keyed by its heading id, or "page/id" where ids repeat across pages) and
// one per page ("page:name"). Each panel heading gets a Guide button; the layout prints the guides as templates
// and the page opens them in a sheet. The text lives in app/guides.json so it reads like prose, not code.

class Guides
{
    private static $all = null;
    public static $used = array();

    private static function load()
    {
        if (self::$all === null) {
            $d = json_decode((string) @file_get_contents(__DIR__ . '/guides.json'), true);
            self::$all = is_array($d) ? $d : array();
        }
        return self::$all;
    }

    /** The guide key for a panel heading on the current page, or null. */
    public static function find($page, $id)
    {
        $all = self::load();
        if (isset($all[$page . '/' . $id])) {
            return $page . '/' . $id;
        }
        return isset($all[$id]) ? $id : null;
    }

    public static function has($key)
    {
        $all = self::load();
        return isset($all[$key]);
    }

    public static function domId($key)
    {
        return 'guide-' . preg_replace('/[^a-z0-9]+/i', '-', $key);
    }

    /** The Guide button for a key, and the key remembered so the layout prints its text. */
    public static function button($key, $label = 'Guide')
    {
        self::$used[$key] = true;
        return '<button class="guide-btn" type="button" data-guide="' . h(self::domId($key)) . '" aria-haspopup="dialog">'
            . View::icon('info') . '<span>' . h($label) . '</span></button>';
    }

    public static function title($key)
    {
        $all = self::load();
        return isset($all[$key]['t']) ? $all[$key]['t'] : 'Guide';
    }

    public static function html($key)
    {
        $all = self::load();
        if (!isset($all[$key])) {
            return '';
        }
        $g = $all[$key];
        $out = '<div class="guide"><p class="g-what">' . h($g['w']) . '</p>';
        if (!empty($g['s'])) {
            $out .= '<h3>How to use it</h3><ol>';
            foreach ($g['s'] as $s) {
                $out .= '<li>' . h($s) . '</li>';
            }
            $out .= '</ol>';
        }
        if (!empty($g['r'])) {
            $out .= '<h3>How to read it</h3><ul>';
            foreach ($g['r'] as $r) {
                $out .= '<li>' . h($r) . '</li>';
            }
            $out .= '</ul>';
        }
        if (!empty($g['e'])) {
            $out .= '<p class="g-eg"><b>Example</b>' . h($g['e']) . '</p>';
        }
        $out .= '<p class="g-more"><a href="' . h(tt_url('/learn')) . '">New to these words? Read the two-minute guide</a></p></div>';
        return $out;
    }

    /** Templates for every guide used on the page, printed once by the layout. */
    public static function templates()
    {
        $out = '';
        foreach (array_keys(self::$used) as $key) {
            $out .= '<template id="' . h(self::domId($key)) . '" data-title="' . h(self::title($key)) . '">' . self::html($key) . '</template>';
        }
        return $out;
    }
}
