<?php
class LightOpenID
{
    public $returnUrl;
    public $required = array();
    public $optional = array();
    public $verify_peer = false;
    protected $server;
    protected $data = array();

    public function __construct($host)
    {
        $this->returnUrl = ($this->isSsl() ? 'https://' : 'http://') . $host . $_SERVER['REQUEST_URI'];
    }

    protected function isSsl()
    {
        return isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] == 'on' || $_SERVER['HTTPS'] == 1)
            || isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] == 'https';
    }

    public function __set($name, $value)
    {
        if ($name === 'realm') $this->data['openid.realm'] = $value;
    }
    public function __get($name)
    {
        return isset($this->data['openid.' . $name]) ? $this->data['openid.' . $name] : null;
    }

    public function authUrl()
    {
        $params = array(
            'openid.ns' => 'http://specs.openid.net/auth/2.0',
            'openid.mode' => 'checkid_setup',
            'openid.return_to' => $this->returnUrl,
            'openid.realm' => ($this->isSsl() ? 'https://' : 'http://') . $_SERVER['HTTP_HOST'],
            'openid.identity' => 'http://specs.openid.net/auth/2.0/identifier_select',
            'openid.claimed_id' => 'http://specs.openid.net/auth/2.0/identifier_select',
        );
        return 'https://steamcommunity.com/openid/login?' . http_build_query($params);
    }

    public function validate()
    {
        $params = array(
            'openid.assoc_handle' => $_GET['openid_assoc_handle'],
            'openid.signed' => $_GET['openid_signed'],
            'openid.sig' => $_GET['openid_sig'],
            'openid.ns' => 'http://specs.openid.net/auth/2.0',
            'openid.mode' => 'check_authentication',
        );
        $signed = explode(',', $_GET['openid_signed']);
        foreach ($signed as $item) {
            $val = $_GET['openid_' . str_replace('.', '_', $item)];
            $val = $_GET['openid_' . str_replace('.', '_', $item)];
            $params['openid.' . $item] = $val;
        }

        $data = http_build_query($params);
        $context = stream_context_create(array(
            'http' => array(
                'method' => 'POST',
                'header' => "Content-Type: application/x-www-form-urlencoded\r\n" .
                    "Content-Length: " . strlen($data) . "\r\n",
                'content' => $data
            )
        ));

        $result = file_get_contents('https://steamcommunity.com/openid/login', false, $context);
        return preg_match('/is_valid\s*:\s*true/i', $result);
    }

    public function getSteamID64()
    {
        if (isset($_GET['openid_claimed_id'])) {
            $ptn = "/^https:\/\/steamcommunity\.com\/openid\/id\/(7[0-9]{15,25})$/";
            preg_match($ptn, $_GET['openid_claimed_id'], $matches);
            return isset($matches[1]) ? $matches[1] : false;
        }
        return false;
    }
}
