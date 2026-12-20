<?php
/**
 * ZipArchive Polyfill
 * * Provides a pure-PHP fallback for creating ZIP archives if the native PHP 
 * ext-zip extension is not installed. Supports open, addFile, and close.
 */

if (!class_exists('ZipArchive', false)) {
    
    class ZipArchive {
        // Class constants matching the native ZipArchive
        const CREATE = 1;
        const OVERWRITE = 8;

        private $filename = '';
        private $files = [];

        /**
         * Initializes the archive
         */
        public function open($filename, $flags = 0) {
            $this->filename = $filename;
            $this->files = [];
            return true;
        }

        /**
         * Adds a file to the archive queue
         */
        public function addFile($filepath, $localname = null) {
            if (!file_exists($filepath)) {
                return false;
            }
            if ($localname === null) {
                $localname = basename($filepath);
            }
            $this->files[] = [
                'path' => $filepath,
                'name' => $localname
            ];
            return true;
        }

        /**
         * Compresses all queued files and writes the ZIP file to disk
         */
        public function close() {
            if (empty($this->filename)) {
                return false;
            }

            $fh = @fopen($this->filename, 'wb');
            if (!$fh) {
                return false;
            }

            $centralDirectory = [];
            $offset = 0;

            foreach ($this->files as $file) {
                $data = file_get_contents($file['path']);
                // Standardize directory separators for ZIP standard
                $name = str_replace('\\', '/', $file['name']);

                $uncompressedSize = strlen($data);
                $crc32 = crc32($data);

                // Handle 0-byte files vs files with content
                if ($uncompressedSize === 0) {
                    $compressedData = '';
                    $compressedSize = 0;
                    $compressionMethod = "\x00\x00"; // 0 = store (no compression)
                } else {
                    $compressedData = gzdeflate($data);
                    $compressedSize = strlen($compressedData);
                    $compressionMethod = "\x08\x00"; // 8 = deflate
                }

                // 1. Local File Header
                $header = "\x50\x4b\x03\x04"; // Signature (PK\3\4)
                $header .= "\x14\x00"; // Version needed to extract (2.0)
                $header .= "\x00\x00"; // General purpose bit flag
                $header .= $compressionMethod; // Compression method
                $header .= "\x00\x00\x00\x00"; // Last mod file time and date (dummy)
                $header .= pack('V', $crc32); // CRC-32
                $header .= pack('V', $compressedSize); // Compressed size
                $header .= pack('V', $uncompressedSize); // Uncompressed size
                $header .= pack('v', strlen($name)); // File name length
                $header .= pack('v', 0); // Extra field length
                $header .= $name;

                fwrite($fh, $header);
                fwrite($fh, $compressedData);

                // 2. Central Directory Record
                $cdRec = "\x50\x4b\x01\x02"; // Signature (PK\1\2)
                $cdRec .= "\x14\x00"; // Version made by (2.0)
                $cdRec .= "\x14\x00"; // Version needed to extract (2.0)
                $cdRec .= "\x00\x00"; // General purpose bit flag
                $cdRec .= $compressionMethod; // Compression method
                $cdRec .= "\x00\x00\x00\x00"; // Last mod file time and date
                $cdRec .= pack('V', $crc32); // CRC-32
                $cdRec .= pack('V', $compressedSize); // Compressed size
                $cdRec .= pack('V', $uncompressedSize); // Uncompressed size
                $cdRec .= pack('v', strlen($name)); // File name length
                $cdRec .= pack('v', 0); // Extra field length
                $cdRec .= pack('v', 0); // File comment length
                $cdRec .= pack('v', 0); // Disk number start
                $cdRec .= pack('v', 0); // Internal file attributes
                $cdRec .= pack('V', 32); // External file attributes (regular file)
                $cdRec .= pack('V', $offset); // Relative offset of local header
                $cdRec .= $name;

                $centralDirectory[] = $cdRec;
                $offset += strlen($header) + strlen($compressedData);
            }

            $cdData = implode('', $centralDirectory);
            $cdSize = strlen($cdData);
            $fileCount = count($this->files);

            // 3. End of Central Directory Record
            $eocd = "\x50\x4b\x05\x06"; // Signature (PK\5\6)
            $eocd .= "\x00\x00"; // Number of this disk
            $eocd .= "\x00\x00"; // Disk where central directory starts
            $eocd .= pack('v', $fileCount); // Number of central directory records on this disk
            $eocd .= pack('v', $fileCount); // Total number of central directory records
            $eocd .= pack('V', $cdSize); // Size of central directory
            $eocd .= pack('V', $offset); // Offset of start of central directory
            $eocd .= pack('v', 0); // ZIP file comment length

            fwrite($fh, $cdData);
            fwrite($fh, $eocd);
            fclose($fh);

            return true;
        }
    }
}