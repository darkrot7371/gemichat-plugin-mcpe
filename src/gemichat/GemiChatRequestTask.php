<?php

namespace gemichat;

use pocketmine\Server;
use pocketmine\scheduler\AsyncTask;

class GemiChatRequestTask extends AsyncTask{

    private $apiKey;
    private $model;
    private $prompt;
    private $senderName;
    private $isPlayer;
    private $timeout;
    private $maxOutputTokens;
    private $caBundlePath;

    public function __construct($apiKey, $model, $prompt, $senderName, $isPlayer, $timeout, $maxOutputTokens, $caBundlePath){
        // PocketMine-MP API 2.0.0 AsyncTask has no public parent constructor.
        $this->apiKey = (string) $apiKey;
        $this->model = (string) $model;
        $this->prompt = (string) $prompt;
        $this->senderName = (string) $senderName;
        $this->isPlayer = (bool) $isPlayer;
        $this->timeout = (int) $timeout;
        $this->maxOutputTokens = (int) $maxOutputTokens;
        $this->caBundlePath = (string) $caBundlePath;
    }

    /**
     * Validate a dotted-decimal IPv4 address without PHP's optional filter extension.
     * PHP 7 builds used by some legacy Android PocketMine packages omit ext-filter.
     */
    private function isValidIPv4($ip){
        if(!is_string($ip) || $ip === ""){
            return false;
        }
        $parts = explode(".", $ip);
        if(count($parts) !== 4){
            return false;
        }
        foreach($parts as $part){
            if($part === "" || preg_match('/\A[0-9]{1,3}\z/', $part) !== 1){
                return false;
            }
            $octet = (int) $part;
            if($octet < 0 || $octet > 255){
                return false;
            }
        }
        return true;
    }

    private function configureTrustedCa($ch){
        if($this->caBundlePath !== "" && is_file($this->caBundlePath) && is_readable($this->caBundlePath)){
            curl_setopt($ch, CURLOPT_CAINFO, $this->caBundlePath);
        }
    }

    /**
     * Resolve a hostname using DNS-over-HTTPS while pinning the resolver hostname
     * to a known resolver IP. This avoids depending on the broken system resolver
     * which is failing in some legacy Android/PHP builds. TLS verification stays on.
     *
     * Returns array("ip" => IPv4 string, "error" => string).
     */
    private function resolveViaDoh($hostname){
        if(!function_exists("curl_init")){
            return array("ip" => "", "error" => "cURL is unavailable, so DNS-over-HTTPS fallback cannot run.");
        }
        if(!defined("CURLOPT_RESOLVE")){
            return array("ip" => "", "error" => "This PHP cURL build lacks CURLOPT_RESOLVE, required to bypass the failing system DNS resolver.");
        }

        $providers = array(
            array(
                "label" => "Cloudflare",
                "host" => "cloudflare-dns.com",
                "ip" => "1.1.1.1",
                "url" => "https://cloudflare-dns.com/dns-query?name=" . rawurlencode($hostname) . "&type=A"
            ),
            array(
                "label" => "Google DNS",
                "host" => "dns.google",
                "ip" => "8.8.8.8",
                "url" => "https://dns.google/resolve?name=" . rawurlencode($hostname) . "&type=A"
            )
        );
        $errors = array();
        foreach($providers as $provider){
            $ch = curl_init($provider["url"]);
            if($ch === false){
                $errors[] = $provider["label"] . ": could not initialize cURL";
                continue;
            }
            $resolveSet = @curl_setopt($ch, constant("CURLOPT_RESOLVE"), array($provider["host"] . ":443:" . $provider["ip"]));
            if(!$resolveSet){
                curl_close($ch);
                $errors[] = $provider["label"] . ": CURLOPT_RESOLVE was rejected by libcurl";
                continue;
            }
            curl_setopt($ch, CURLOPT_HTTPGET, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array("Accept: application/dns-json"));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(5, $this->timeout));
            curl_setopt($ch, CURLOPT_TIMEOUT, min(8, $this->timeout));
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            $this->configureTrustedCa($ch);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = (string) curl_error($ch);
            curl_close($ch);

            if($body === false || $body === null){
                $errors[] = $provider["label"] . ": " . ($err !== "" ? $err : "HTTPS request failed");
                continue;
            }
            if($code < 200 || $code >= 300){
                $errors[] = $provider["label"] . ": HTTP " . $code;
                continue;
            }
            $decoded = json_decode($body, true);
            if(!is_array($decoded) || !isset($decoded["Answer"]) || !is_array($decoded["Answer"])){
                $errors[] = $provider["label"] . ": DNS response had no Answer records";
                continue;
            }
            foreach($decoded["Answer"] as $answer){
                if(isset($answer["type"]) && (int) $answer["type"] === 1 && isset($answer["data"]) && $this->isValidIPv4((string) $answer["data"])){
                    return array("ip" => (string) $answer["data"], "error" => "");
                }
            }
            $errors[] = $provider["label"] . ": no IPv4 A record was returned";
        }
        return array("ip" => "", "error" => implode("; ", $errors));
    }

    public function onRun(){
        $host = "generativelanguage.googleapis.com";
        $payload = json_encode(array(
            "systemInstruction" => array(
                "parts" => array(array("text" => "You are Gemini in a Minecraft Bedrock server. Keep answers concise and appropriate for a general audience. Do not claim you can execute Minecraft commands or change the server."))
            ),
            "contents" => array(
                array("role" => "user", "parts" => array(array("text" => $this->prompt)))
            ),
            "generationConfig" => array("maxOutputTokens" => $this->maxOutputTokens)
        ), JSON_UNESCAPED_UNICODE);

        if($payload === false){
            $this->setResult(array("ok" => false, "message" => "Could not encode the request."));
            return;
        }
        if(!function_exists("curl_init")){
            $this->setResult(array("ok" => false, "message" => "This PocketMine PHP build has no cURL support; HTTPS cannot be safely attempted with the current DNS failure."));
            return;
        }
        if(!defined("CURLOPT_RESOLVE")){
            $this->setResult(array("ok" => false, "message" => "Native DNS is failing and this cURL build lacks CURLOPT_RESOLVE, so the plugin cannot bypass DNS. Use a compatible PocketMine/PHP build."));
            return;
        }

        // Try the PHP resolver first, then use DNS-over-HTTPS if it returns the hostname unchanged.
        $resolvedIp = @gethostbyname($host);
        if($resolvedIp === $host || !$this->isValidIPv4((string) $resolvedIp)){
            $doh = $this->resolveViaDoh($host);
            if($doh["ip"] === ""){
                $detail = trim((string) $doh["error"]);
                $message = "Native DNS failed; DNS-over-HTTPS fallback also failed.";
                if($detail !== ""){
                    $message .= " " . $detail;
                }
                $this->setResult(array("ok" => false, "message" => substr($message, 0, 220)));
                return;
            }
            $resolvedIp = $doh["ip"];
        }

        // If the configured model is temporarily overloaded (HTTP 503), try
        // stable, supported Flash models automatically. Only switch models for 503;
        // other HTTP errors should be reported as-is.
        $modelsToTry = array($this->model);
        foreach(array("gemini-3.5-flash-lite", "gemini-3.6-flash") as $fallbackModel){
            if($fallbackModel !== $this->model && !in_array($fallbackModel, $modelsToTry, true)){
                $modelsToTry[] = $fallbackModel;
            }
        }

        $response = false;
        $httpCode = 0;
        $transportError = "";
        foreach($modelsToTry as $tryModel){
            $url = "https://" . $host . "/v1beta/models/" . rawurlencode($tryModel) . ":generateContent";
            $ch = curl_init($url);
            if($ch === false){
                $this->setResult(array("ok" => false, "message" => "Could not initialize cURL."));
                return;
            }
            // Keep the URL hostname for HTTP Host and TLS SNI/certificate validation, but pin the connection to the resolved IPv4.
            $resolveSet = @curl_setopt($ch, constant("CURLOPT_RESOLVE"), array($host . ":443:" . $resolvedIp));
            if(!$resolveSet){
                curl_close($ch);
                $this->setResult(array("ok" => false, "message" => "libcurl rejected CURLOPT_RESOLVE; cannot bypass the broken DNS resolver."));
                return;
            }
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                "Content-Type: application/json",
                "x-goog-api-key: " . $this->apiKey,
                "Expect:"
            ));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            // Older Android/libcurl builds can stall with HTTP/2 or 100-continue.
            // HTTP/1.1 plus an empty Expect header is more compatible with legacy PHP.
            if(defined("CURL_HTTP_VERSION_1_1")){
                curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_1_1);
            }
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, min(20, $this->timeout));
            curl_setopt($ch, CURLOPT_TIMEOUT, $this->timeout);
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
            $this->configureTrustedCa($ch);
            $response = curl_exec($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $transportError = (string) curl_error($ch);
            curl_close($ch);

            if($response === false || $response === null){
                $message = $transportError !== "" ? $transportError : "Network request failed.";
                $this->setResult(array("ok" => false, "message" => substr($message, 0, 220)));
                return;
            }
            if($httpCode !== 503){
                break;
            }
        }

        $decoded = json_decode($response, true);
        if($httpCode < 200 || $httpCode >= 300){
            $message = "HTTP " . $httpCode . " error.";
            if(is_array($decoded) && isset($decoded["error"]["message"])){ $message .= " " . (string) $decoded["error"]["message"]; }
            $this->setResult(array("ok" => false, "message" => substr($message, 0, 220)));
            return;
        }

        if(is_array($decoded) && isset($decoded["candidates"][0]["content"]["parts"]) && is_array($decoded["candidates"][0]["content"]["parts"])){
            $answer = "";
            foreach($decoded["candidates"][0]["content"]["parts"] as $part){
                if(isset($part["text"])){ $answer .= (string) $part["text"]; }
            }
            if(trim($answer) !== ""){
                $this->setResult(array("ok" => true, "text" => $answer));
                return;
            }
        }

        $message = "Gemini returned no text. Check the API key, model access, and API error details.";
        if(is_array($decoded) && isset($decoded["promptFeedback"]["blockReason"])){
            $message = "Gemini blocked the prompt (" . $decoded["promptFeedback"]["blockReason"] . "). Try a different question.";
        }elseif(is_array($decoded) && isset($decoded["error"]["message"])){
            $message = (string) $decoded["error"]["message"];
        }
        $this->setResult(array("ok" => false, "message" => substr($message, 0, 220)));
    }

    public function onCompletion(Server $server){
        $plugin = $server->getPluginManager()->getPlugin("GemiChat");
        if($plugin instanceof GemiChat){
            $result = $this->getResult();
            if(!is_array($result)){
                $result = array("ok" => false, "message" => "Async request did not return a result.");
            }
            $plugin->handleTaskResult($this->senderName, $this->isPlayer, $result);
        }
    }
}
