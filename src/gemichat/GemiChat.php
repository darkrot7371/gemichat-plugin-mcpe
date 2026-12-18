<?php

namespace gemichat;

use pocketmine\Player;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\TextFormat;

class GemiChat extends PluginBase implements Listener{

    private $cooldowns = array();
    private $pendingRequests = 0;
    private $maxPendingRequests = 3;

    /** Ensure the bundled CA file is actually materialized in the plugin data folder.
     * Some old PocketMine/Android plugin loaders silently fail to save embedded resources,
     * so use several compatible ways to extract it and report the outcome in the console.
     */
    private function ensureCaBundle(){
        $path = $this->getDataFolder() . "cacert.pem";
        if(is_file($path) && is_readable($path) && @filesize($path) > 100000){
            $this->getLogger()->info("CA bundle ready (" . (int) @filesize($path) . " bytes; readable).");
            return;
        }

        if(!is_dir($this->getDataFolder())){
            @mkdir($this->getDataFolder(), 0777, true);
        }

        // First try PocketMine's resource API.
        $contents = false;
        if(method_exists($this, "getResource")){
            $resource = @$this->getResource("cacert.pem");
            if(is_resource($resource)){
                $read = stream_get_contents($resource);
                fclose($resource);
                if(is_string($read) && strlen($read) > 100000){
                    $contents = $read;
                }
            }
        }

        // Fallback: read the embedded file directly from this PHAR archive.
        if(!is_string($contents) || strlen($contents) <= 100000){
            $pluginFile = $this->getFile();
            if(is_string($pluginFile) && $pluginFile !== ""){
                $uri = (strpos($pluginFile, "phar://") === 0)
                    ? rtrim($pluginFile, "/") . "/resources/cacert.pem"
                    : "phar://" . $pluginFile . "/resources/cacert.pem";
                $read = @file_get_contents($uri);
                if(is_string($read) && strlen($read) > 100000){
                    $contents = $read;
                }
            }
        }

        if(is_string($contents) && strlen($contents) > 100000){
            $written = @file_put_contents($path, $contents, LOCK_EX);
            if($written !== false && $written > 100000 && is_readable($path)){
                $this->getLogger()->info("CA bundle extracted successfully (" . (int) $written . " bytes).");
                return;
            }
        }

        $this->getLogger()->warning("CA bundle extraction FAILED. data-folder writable=" . (is_writable($this->getDataFolder()) ? "yes" : "no") . "; embedded resource readable=" . ((is_string($contents) && strlen($contents) > 100000) ? "yes" : "no") . ". HTTPS remains certificate-verified and requests may fail.");
    }

    public function onEnable(){
        $this->saveDefaultConfig();
        // Bundle a trusted CA store for legacy Android PHP/cURL builds that lack one.
        @$this->saveResource("cacert.pem", false);
        $this->ensureCaBundle();
        $this->getServer()->getPluginManager()->registerEvents($this, $this);
        $this->getLogger()->info(TextFormat::GREEN . "GemiChat is enabled! Use /gemichat <message> to ask Gemini anything.");

        if(trim((string) $this->getConfig()->get("api-key", "")) === ""){
            $this->getLogger()->warning("Gemini API key is missing. Set api-key in plugins/GemiChat/config.yml, then restart the server.");
        }
    }

    /** Return the requested word-by-word Dark Rot branding colors. */
    private function getBrandingText(){
        return TextFormat::DARK_GREEN . "Made "
            . TextFormat::RED . "by "
            . TextFormat::GREEN . "Dark "
            . TextFormat::BLACK . "Rot"
            . TextFormat::RESET;
    }

    /** Send the help tip and Dark Rot credit when a player joins. */
    public function onPlayerJoin(PlayerJoinEvent $event){
        $event->getPlayer()->sendMessage(
            TextFormat::GREEN . "GemiChat is enabled! Use /gemichat <message> to ask Gemini anything. "
            . $this->getBrandingText()
        );
    }

    public function onCommand(CommandSender $sender, Command $command, $label, array $args){
        if(strtolower($command->getName()) !== "gemichat"){
            return false;
        }

        if(!$sender->hasPermission("gemichat.command")){
            $sender->sendMessage(TextFormat::RED . "You do not have permission to use GemiChat.");
            return true;
        }

        if(count($args) === 0){
            $sender->sendMessage(TextFormat::YELLOW . "Usage: /gemichat <message>");
            $sender->sendMessage($this->getBrandingText());
            return true;
        }

        $apiKey = trim((string) $this->getConfig()->get("api-key", ""));
        if($apiKey === ""){
            $sender->sendMessage(TextFormat::RED . "GemiChat is not configured: the server owner must add a Gemini API key.");
            return true;
        }

        $message = trim(implode(" ", $args));
        preg_match_all('/./us', $message, $characters);
        $length = isset($characters[0]) ? count($characters[0]) : strlen($message);
        $maxLength = max(1, min(1000, (int) $this->getConfig()->get("max-prompt-length", 300)));
        if($length > $maxLength){
            $sender->sendMessage(TextFormat::RED . "Your message is too long. Limit: " . $maxLength . " characters.");
            return true;
        }

        $isPlayer = $sender instanceof Player;
        $senderName = $sender->getName();
        $cooldown = max(0, min(300, (int) $this->getConfig()->get("cooldown-seconds", 15)));
        if($isPlayer && isset($this->cooldowns[$senderName])){
            $remaining = $cooldown - (time() - $this->cooldowns[$senderName]);
            if($remaining > 0){
                $sender->sendMessage(TextFormat::RED . "Please wait " . $remaining . "s before asking Gemini again.");
                return true;
            }
        }

        if($this->pendingRequests >= $this->maxPendingRequests){
            $sender->sendMessage(TextFormat::RED . "GemiChat is busy right now. Please try again shortly.");
            return true;
        }

        $model = trim((string) $this->getConfig()->get("model", "gemini-3.8-flash"));
        if($model === ""){
            $model = "gemini-3.8-flash";
        }
        $timeout = max(5, min(120, (int) $this->getConfig()->get("timeout-seconds", 60)));
        $maxOutputTokens = max(64, min(1024, (int) $this->getConfig()->get("max-output-tokens", 512)));

        if($isPlayer){
            $this->cooldowns[$senderName] = time();
        }

        $this->pendingRequests++;
        $sender->sendMessage(TextFormat::YELLOW . "Sending your question to Gemini...");
        $this->getServer()->getScheduler()->scheduleAsyncTask(
            new GemiChatRequestTask($apiKey, $model, $message, $senderName, $isPlayer, $timeout, $maxOutputTokens, $this->getDataFolder() . "cacert.pem")
        );
        return true;
    }

    /** Called on the main server thread when the async request completes. */
    public function handleTaskResult($senderName, $isPlayer, array $result){
        $this->pendingRequests = max(0, $this->pendingRequests - 1);

        if($isPlayer){
            $sender = $this->getServer()->getPlayerExact($senderName);
            if($sender === null){
                return;
            }
        }else{
            $sender = null;
        }

        if(!isset($result["ok"]) || !$result["ok"]){
            $error = isset($result["message"]) ? (string) $result["message"] : "Unknown API error.";
            if($sender !== null){
                $sender->sendMessage(TextFormat::RED . "Gemini request failed: " . $error);
                $sender->sendMessage($this->getBrandingText());
            }else{
                $this->getLogger()->warning("Gemini request failed: " . $error);
            }
            return;
        }

        $text = trim((string) $result["text"]);
        if($text === ""){
            $text = "Gemini returned an empty response.";
        }
        // Keep chat output manageable and avoid excessive multi-message spam.
        if(strlen($text) > 8000){
            $text = substr($text, 0, 8000) . "... [truncated]";
        }
        $lines = explode("\n", wordwrap($text, 160, "\n", true));
        if(count($lines) > 30){
            $lines = array_slice($lines, 0, 30);
            $lines[] = "... [response truncated]";
        }

        if($sender !== null){
            foreach($lines as $line){
                $sender->sendMessage(TextFormat::AQUA . "[Gemini] " . TextFormat::WHITE . $line);
            }
            $sender->sendMessage($this->getBrandingText());
        }else{
            foreach($lines as $line){
                $this->getLogger()->info("[Gemini] " . $line);
            }
        }
    }
}
