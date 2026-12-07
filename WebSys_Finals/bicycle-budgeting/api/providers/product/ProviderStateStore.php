<?php

/**
 * Persistent JSON storage with atomic locking. No DB schema changes.
 * Corrupted files are treated as empty state.
 */
class ProviderStateStore
{
    private $storageDir;

    public function __construct($storageDir = null)
    {
        if ($storageDir !== null) $this->storageDir = rtrim($storageDir, DIRECTORY_SEPARATOR);
        else {
            $configured = getenv('PRODUCT_PROVIDER_STORAGE');
            $this->storageDir = $configured !== false && trim($configured) !== '' ? rtrim(trim($configured), DIRECTORY_SEPARATOR) : __DIR__ . '/storage';
        }
        if (!is_dir($this->storageDir)) @mkdir($this->storageDir, 0755, true);
    }

    public function getStorageDir()
    {
        return $this->storageDir;
    }

    public function path($name)
    {
        return $this->storageDir . DIRECTORY_SEPARATOR . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $name) . '.json';
    }

    public function read($name)
    {
        $path = $this->path($name);
        if (!is_file($path)) return array();
        $raw = @file_get_contents($path);
        if ($raw === false || trim($raw) === '') return array();
        $data = json_decode($raw, true);
        return is_array($data) ? $data : array();
    }

    /**
     * Atomic read-modify-write under exclusive lock.
     * Callable receives array $state and returns array('state'=>..., 'result'=>...).
     */
    public function update($name, $callback)
    {
        if (!is_dir($this->storageDir)) @mkdir($this->storageDir, 0755, true);
        $path = $this->path($name);
        $handle = @fopen($path, 'c+');
        if ($handle === false) return array('success' => false, 'message' => 'Persistent provider storage unavailable.');

        if (!flock($handle, LOCK_EX)) {
            fclose($handle);
            return array('success' => false, 'message' => 'Could not lock provider state.');
        }

        $raw = stream_get_contents($handle);
        $state = array();
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) $state = $decoded;
        }

        try {
            $result = call_user_func($callback, $state);
            if (!is_array($result)) throw new Exception('Invalid provider state callback result.');
            $newState = isset($result['state']) && is_array($result['state']) ? $result['state'] : $state;
            $outcome = isset($result['result']) ? $result['result'] : null;

            $json = json_encode($newState);
            if ($json === false) throw new Exception('Could not encode provider state.');

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, $json);
            fflush($handle);
            flock($handle, LOCK_UN);
            fclose($handle);

            return array('success' => true, 'result' => $outcome, 'state' => $newState);
        } catch (Exception $error) {
            flock($handle, LOCK_UN);
            fclose($handle);
            error_log('Provider state update failed: ' . $error->getMessage());
            return array('success' => false, 'message' => 'Provider persistent state update failed.');
        }
    }
}
