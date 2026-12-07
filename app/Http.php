<?php
// Thin cURL wrapper with parallel requests.

class Http
{
    private static function handle($req)
    {
        $ch = curl_init();
        $headers = isset($req['headers']) ? $req['headers'] : array();
        $headers[] = 'Accept: application/json';
        $opts = array(
            CURLOPT_URL => $req['url'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => isset($req['timeout']) ? $req['timeout'] : 15,
            CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => isset($req['ua']) ? $req['ua'] : 'Tolltale/1.0 (+solana trade cost desk)',
            CURLOPT_HTTPHEADER => $headers,
        );
        if (isset($req['body'])) {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = $req['body'];
        }
        curl_setopt_array($ch, $opts);
        return $ch;
    }

    /** @return array(status, body, error) */
    public static function request($req)
    {
        $ch = self::handle($req);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return array($status, $body === false ? '' : $body, $err);
    }

    public static function getJson($url, $headers = array(), $timeout = 15)
    {
        list($status, $body, $err) = self::request(array('url' => $url, 'headers' => $headers, 'timeout' => $timeout));
        if ($status < 200 || $status >= 300) {
            throw new UpstreamError('HTTP ' . $status . ' from ' . parse_url($url, PHP_URL_HOST) . ($err ? ' (' . $err . ')' : ''), $status);
        }
        $d = json_decode($body, true);
        if (!is_array($d)) {
            throw new UpstreamError('Bad JSON from ' . parse_url($url, PHP_URL_HOST));
        }
        return $d;
    }

    public static function postJson($url, $payload, $headers = array(), $timeout = 20)
    {
        $headers[] = 'Content-Type: application/json';
        list($status, $body, $err) = self::request(array(
            'url' => $url,
            'headers' => $headers,
            'timeout' => $timeout,
            'body' => json_encode($payload, JSON_UNESCAPED_SLASHES),
        ));
        $d = json_decode($body, true);
        if ($status < 200 || $status >= 300) {
            $msg = is_array($d) && isset($d['error']) ? (is_string($d['error']) ? $d['error'] : json_encode($d['error'])) : ('HTTP ' . $status);
            throw new UpstreamError($msg, $status);
        }
        if (!is_array($d)) {
            throw new UpstreamError('Bad JSON from ' . parse_url($url, PHP_URL_HOST));
        }
        return $d;
    }

    /**
     * Runs requests in parallel, at most $concurrency at a time.
     * @param array $reqs key => request
     * @return array key => array(status, body, error)
     */
    public static function multi($reqs, $concurrency = 8)
    {
        $out = array();
        if (!$reqs) {
            return $out;
        }
        $queue = $reqs;
        $mh = curl_multi_init();
        $active = array();
        $add = function () use (&$queue, &$active, $mh) {
            if (!$queue) {
                return false;
            }
            reset($queue);
            $k = key($queue);
            $req = $queue[$k];
            unset($queue[$k]);
            $ch = Http::handleFor($req);
            curl_multi_add_handle($mh, $ch);
            $active[(int) $ch] = array($k, $ch);
            return true;
        };
        for ($i = 0; $i < $concurrency; $i++) {
            if (!$add()) {
                break;
            }
        }
        do {
            $status = curl_multi_exec($mh, $running);
            if ($running) {
                curl_multi_select($mh, 0.5);
            }
            while ($info = curl_multi_info_read($mh)) {
                $ch = $info['handle'];
                $id = (int) $ch;
                if (!isset($active[$id])) {
                    continue;
                }
                list($k) = $active[$id];
                $body = curl_multi_getcontent($ch);
                $out[$k] = array((int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body === null ? '' : $body, curl_error($ch));
                curl_multi_remove_handle($mh, $ch);
                curl_close($ch);
                unset($active[$id]);
                $add();
                $running = true;
            }
        } while (($running || $active) && $status === CURLM_OK);
        curl_multi_close($mh);
        return $out;
    }

    /** Public for the closure in multi(). */
    public static function handleFor($req)
    {
        return self::handle($req);
    }
}
