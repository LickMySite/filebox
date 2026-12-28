CREATE TABLE IF NOT EXISTS files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    filename VARCHAR(255) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    file_path VARCHAR(500),
    file_type VARCHAR(100),
    file_size BIGINT UNSIGNED,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS drives (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    volume_serial VARCHAR(40) NOT NULL,
    volume_label VARCHAR(255) NOT NULL DEFAULT '',
    base_path VARCHAR(1024) NOT NULL DEFAULT '',
    last_root VARCHAR(1024) NOT NULL,
    scan_version INT UNSIGNED NOT NULL DEFAULT 0,
    scanned_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX drives_volume (volume_serial)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS drive_files (
    id INT AUTO_INCREMENT PRIMARY KEY,
    drive_id INT NOT NULL,
    path_hash BINARY(20) NOT NULL,
    relative_path VARCHAR(4096) NOT NULL,
    name VARCHAR(255) NOT NULL,
    kind VARCHAR(10) NOT NULL,
    file_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
    modified_at BIGINT NOT NULL DEFAULT 0,
    scan_version INT UNSIGNED NOT NULL,
    UNIQUE KEY drive_files_path (drive_id, path_hash),
    INDEX drive_files_kind (drive_id, kind),
    CONSTRAINT drive_files_drive FOREIGN KEY (drive_id) REFERENCES drives (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS media_titles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    tmdb_type VARCHAR(5) NOT NULL,
    tmdb_id INT UNSIGNED NOT NULL,
    title VARCHAR(255) NOT NULL,
    year SMALLINT UNSIGNED NULL,
    overview TEXT NULL,
    genres VARCHAR(255) NOT NULL DEFAULT '',
    runtime SMALLINT UNSIGNED NULL,
    rating DECIMAL(3,1) NULL,
    poster VARCHAR(64) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY media_titles_tmdb (tmdb_type, tmdb_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS drive_file_media (
    drive_file_id INT PRIMARY KEY,
    title_id INT NULL,
    status VARCHAR(10) NOT NULL,
    season SMALLINT UNSIGNED NULL,
    episode SMALLINT UNSIGNED NULL,
    episode_title VARCHAR(255) NULL,
    episode_overview TEXT NULL,
    looked_up_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX drive_file_media_title (title_id),
    CONSTRAINT drive_file_media_file FOREIGN KEY (drive_file_id) REFERENCES drive_files (id) ON DELETE CASCADE,
    CONSTRAINT drive_file_media_title FOREIGN KEY (title_id) REFERENCES media_titles (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS drive_file_state (
    drive_file_id INT PRIMARY KEY,
    favorite BOOLEAN NOT NULL DEFAULT FALSE,
    progress_seconds DOUBLE NOT NULL DEFAULT 0,
    CONSTRAINT drive_file_state_file FOREIGN KEY (drive_file_id) REFERENCES drive_files (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS collections (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS collection_files (
    collection_id INT NOT NULL,
    drive_file_id INT NOT NULL,
    position BIGINT NOT NULL,
    PRIMARY KEY (collection_id, drive_file_id),
    INDEX collection_files_order (collection_id, position, drive_file_id),
    CONSTRAINT collection_files_collection FOREIGN KEY (collection_id) REFERENCES collections (id) ON DELETE CASCADE,
    CONSTRAINT collection_files_file FOREIGN KEY (drive_file_id) REFERENCES drive_files (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;