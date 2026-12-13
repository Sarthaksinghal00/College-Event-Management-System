CREATE DATABASE IF NOT EXISTS event_management;
USE event_management;

CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    full_name VARCHAR(200),
    department VARCHAR(100),
    phone VARCHAR(20),
    role ENUM('admin', 'faculty', 'student') DEFAULT 'student',
    is_active INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_role (role),
    INDEX idx_username (username),
    INDEX idx_department (department)
);


CREATE TABLE IF NOT EXISTS students (
    id INT PRIMARY KEY AUTO_INCREMENT,
    student_id_unique VARCHAR(50) NOT NULL UNIQUE,
    full_name VARCHAR(200) NOT NULL,
    email VARCHAR(150),
    phone VARCHAR(20),
    department VARCHAR(100),
    semester INT,
    roll_number VARCHAR(50),
    is_active INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_student_id (student_id_unique),
    INDEX idx_department (department),
    INDEX idx_semester (semester)
);


CREATE TABLE IF NOT EXISTS events (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id_unique VARCHAR(50) NOT NULL UNIQUE,
    event_name VARCHAR(200) NOT NULL,
    event_type ENUM('single', 'team') DEFAULT 'single',
    description TEXT,
    start_date DATE,
    end_date DATE,
    start_time TIME,
    end_time TIME,
    location VARCHAR(200),
    seat_capacity INT DEFAULT 100,
    registered_count INT DEFAULT 0,
    team_size INT DEFAULT 1,
    status VARCHAR(50) DEFAULT 'Upcoming',
    created_by INT,
    is_active INT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_event_id (event_id_unique),
    INDEX idx_start_date (start_date),
    INDEX idx_event_type (event_type),
    INDEX idx_status (status)
);


CREATE TABLE IF NOT EXISTS event_faculty (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id INT NOT NULL,
    faculty_id INT NOT NULL,
    role VARCHAR(50) DEFAULT 'coordinator',
    assigned_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_event_faculty (event_id, faculty_id),
    INDEX idx_event_id (event_id),
    INDEX idx_faculty_id (faculty_id)
);


CREATE TABLE IF NOT EXISTS event_registrations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id INT NOT NULL,
    student_id INT,
    team_name VARCHAR(120),
    student_email VARCHAR(150),
    status ENUM('registered', 'confirmed', 'cancelled') DEFAULT 'registered',
    registration_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    INDEX idx_event_id (event_id),
    INDEX idx_status (status)
);


CREATE TABLE IF NOT EXISTS judgments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    event_id INT NOT NULL,
    faculty_id INT,
    participant_name VARCHAR(200),
    score INT,
    comments TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id) ON DELETE CASCADE,
    FOREIGN KEY (faculty_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_event_id (event_id),
    INDEX idx_faculty_id (faculty_id)
);


CREATE TABLE IF NOT EXISTS contact_messages (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(200) NOT NULL,
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(20),
    subject VARCHAR(255),
    message TEXT NOT NULL,
    status ENUM('new', 'read', 'replied') DEFAULT 'new',
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status (status)
);

