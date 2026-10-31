<?php
/**
 * ID Token 校验类（不依赖 Composer）
 *
 * 按 ID Token header 中的 kid 从 JWKS 取对应公钥，校验 RS256 签名，
 * 并校验 iss / aud / exp 声明与 nonce 防重放。未通过校验的 claims 不得使用。
 */

class IDTokenVerifier
{
    private $issuer;
    private $clientId;
    private $jwksUri;
    private $cacheFile;
    private $cacheTtl = 3600;

    /**
     * @param string $issuer   OIDC Issuer
     * @param string $clientId 客户端ID（用于校验收到的 aud）
     * @param string $jwksUri  JWKS 端点（取自 Well-Known 配置）
     * @param string|null $cacheDir JWKS 缓存目录
     */
    public function __construct($issuer, $clientId, $jwksUri, $cacheDir = null)
    {
        if (!$jwksUri) {
            throw new Exception('Well-Known配置缺少 jwks_uri');
        }
        $this->issuer = $issuer;
        $this->clientId = $clientId;
        $this->jwksUri = $jwksUri;

        if ($cacheDir === null) {
            $cacheDir = __DIR__ . '/cache';
        }
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $this->cacheFile = $cacheDir . '/jwks_' . md5($jwksUri) . '.json';
    }

    /**
     * 校验 ID Token
     *
     * @param string $idToken
     * @param string|null $nonce 登录时生成并存于会话的 nonce
     * @return array 校验通过的 claims
     * @throws Exception 校验失败
     */
    public function verify($idToken, $nonce = null)
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new Exception('ID Token 格式不正确');
        }

        $header = $this->decodeJson($parts[0]);
        $claims = $this->decodeJson($parts[1]);
        $signature = $this->base64UrlDecode($parts[2]);

        if (!isset($header['alg']) || $header['alg'] !== 'RS256') {
            throw new Exception('不支持的签名算法: ' . (isset($header['alg']) ? $header['alg'] : 'missing'));
        }

        $kid = isset($header['kid']) ? $header['kid'] : null;
        $pem = $this->getPublicKeyPem($kid);

        $signResult = openssl_verify($parts[0] . '.' . $parts[1], $signature, $pem, OPENSSL_ALGO_SHA256);
        if ($signResult !== 1) {
            throw new Exception('签名校验失败');
        }

        if (!isset($claims['iss']) || $claims['iss'] !== $this->issuer) {
            throw new Exception('iss 不匹配');
        }

        if (!isset($claims['aud'])) {
            throw new Exception('ID Token 缺少 aud');
        }
        $aud = $claims['aud'];
        $audMatched = is_array($aud)
            ? in_array($this->clientId, $aud, true)
            : ($aud === $this->clientId);
        if (!$audMatched) {
            throw new Exception('aud 不匹配');
        }

        if (!isset($claims['exp']) || (int)$claims['exp'] < time()) {
            throw new Exception('ID Token 已过期或缺少 exp');
        }

        if ($nonce !== null && $nonce !== '' &&
            (!isset($claims['nonce']) || !hash_equals((string)$nonce, (string)$claims['nonce']))) {
            throw new Exception('nonce 不匹配');
        }

        return $claims;
    }

    /**
     * 按 kid 获取 PEM 公钥；kid 未命中时强制刷新一次 JWKS（兼容密钥轮换）
     */
    private function getPublicKeyPem($kid)
    {
        $matched = $this->findKey($this->getKeys(false), $kid);
        if ($matched === null) {
            $matched = $this->findKey($this->getKeys(true), $kid);
        }
        if ($matched === null) {
            throw new Exception('JWKS 中找不到 kid 对应的公钥: ' . ($kid === null ? '(未提供 kid)' : $kid));
        }
        return $this->jwkToPem($matched);
    }

    private function findKey($keys, $kid)
    {
        foreach ($keys as $key) {
            if (!isset($key['kty']) || $key['kty'] !== 'RSA') {
                continue;
            }
            if ($kid === null) {
                return $key;
            }
            if (isset($key['kid']) && $key['kid'] === $kid) {
                return $key;
            }
        }
        return null;
    }

    /**
     * 获取 JWKS 公钥列表（带本地缓存）
     */
    private function getKeys($forceRefresh = false)
    {
        if (!$forceRefresh && file_exists($this->cacheFile)) {
            $cached = json_decode(file_get_contents($this->cacheFile), true);
            if ($cached && isset($cached['expires_at'], $cached['keys'])
                && $cached['expires_at'] > time() && !empty($cached['keys'])) {
                return $cached['keys'];
            }
        }

        $ch = curl_init($this->jwksUri);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new Exception('获取 JWKS 失败: ' . $curlError);
        }
        if ($httpCode !== 200) {
            throw new Exception('获取 JWKS 失败，HTTP状态码: ' . $httpCode);
        }

        $data = json_decode($response, true);
        if (!isset($data['keys']) || !is_array($data['keys'])) {
            throw new Exception('JWKS 响应格式不正确');
        }

        @file_put_contents($this->cacheFile, json_encode([
            'keys' => $data['keys'],
            'expires_at' => time() + $this->cacheTtl,
        ], JSON_PRETTY_PRINT));

        return $data['keys'];
    }

    /**
     * 将 RSA JWK（n / e）转换为 PEM 公钥
     */
    private function jwkToPem($jwk)
    {
        if (!isset($jwk['n'], $jwk['e'])) {
            throw new Exception('JWK 缺少 RSA 参数');
        }

        $modulus = $this->asn1Integer($this->base64UrlDecode($jwk['n']));
        $exponent = $this->asn1Integer($this->base64UrlDecode($jwk['e']));
        $rsaPublicKey = $this->asn1Sequence($modulus . $exponent);

        // AlgorithmIdentifier: OID 1.2.840.113549.1.1.1 (rsaEncryption) + NULL
        $algorithmId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03" . $this->asn1Length(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $spki = $this->asn1Sequence($algorithmId . $bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($spki), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function asn1Length($len)
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = '';
        while ($len > 0) {
            $bytes = chr($len & 0xFF) . $bytes;
            $len >>= 8;
        }
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private function asn1Integer($bytes)
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        // 正整数符号位：最高位为 1 时补 0x00
        if (ord($bytes[0]) & 0x80) {
            $bytes = "\x00" . $bytes;
        }
        return "\x02" . $this->asn1Length(strlen($bytes)) . $bytes;
    }

    private function asn1Sequence($bytes)
    {
        return "\x30" . $this->asn1Length(strlen($bytes)) . $bytes;
    }

    private function base64UrlDecode($data)
    {
        $decoded = base64_decode(strtr($data, '-_', '+/'));
        if ($decoded === false) {
            throw new Exception('Base64URL 解码失败');
        }
        return $decoded;
    }

    private function decodeJson($segment)
    {
        $json = json_decode($this->base64UrlDecode($segment), true);
        if (!is_array($json)) {
            throw new Exception('JWT 段解析失败');
        }
        return $json;
    }
}
