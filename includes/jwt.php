<?php
// Classe utilitaire pour l'implémentation de la sécurité JWT (JSON Web Tokens)
class JWT {
    
    // Encodage Base64Url
    private static function base64url_encode($data) {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
    
    // Décodage Base64Url
    private static function base64url_decode($data) {
        return base64_decode(str_pad(strtr($data, '-_', '+/'), strlen($data) % 4, '=', STR_PAD_RIGHT));
    }
    
    /**
     * Génère un token JWT
     */
    public static function generate($payload, $secret, $expiry = 3600) {
        $header = json_encode(['alg' => 'HS256', 'typ' => 'JWT']);
        
        // Ajouter les timstamps standard JWT
        $payload['iat'] = time();
        $payload['exp'] = time() + $expiry;
        
        $base64UrlHeader = self::base64url_encode($header);
        $base64UrlPayload = self::base64url_encode(json_encode($payload));
        
        // Créer la signature HMAC-SHA256
        $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $secret, true);
        $base64UrlSignature = self::base64url_encode($signature);
        
        return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
    }
    
    /**
     * Valide et décode un token JWT
     * Retourne le payload si valide, false sinon
     */
    public static function validate($token, $secret) {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return false;
        }
        
        list($base64UrlHeader, $base64UrlPayload, $base64UrlSignature) = $parts;
        
        // Vérifier la signature
        $signature = self::base64url_decode($base64UrlSignature);
        $expectedSignature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, $secret, true);
        
        if (!hash_equals($signature, $expectedSignature)) {
            return false; // Signature invalide
        }
        
        $payload = json_decode(self::base64url_decode($base64UrlPayload), true);
        
        // Vérifier la date d'expiration
        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return false; // Token expiré
        }
        
        return $payload;
    }
}
