
CREATE TABLE students (
    student_id TEXT PRIMARY KEY, 
    name TEXT NOT NULL,
    password TEXT NOT NULL, 
    hostel_name TEXT,
    room_no TEXT, 
    email TEXT UNIQUE NOT NULL,
    address TEXT,
    contact_no TEXT,
    department TEXT,
    role TEXT DEFAULT 'student'
);


CREATE TABLE maintenance_staff (
    staff_id TEXT PRIMARY KEY,
    name TEXT NOT NULL,
    password TEXT NOT NULL, 
    email TEXT UNIQUE NOT NULL,
    category TEXT NOT NULL, 
    contact_no TEXT,
    address TEXT,
    role TEXT DEFAULT 'maintenance'
);


CREATE TABLE complaints (
    complaint_id INTEGER PRIMARY KEY AUTOINCREMENT,
    student_id TEXT NOT NULL,
    category TEXT NOT NULL,
    details TEXT NOT NULL,
    status TEXT DEFAULT 'Pending', 
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    feedback_submitted INTEGER DEFAULT 0, 
    FOREIGN KEY (student_id) REFERENCES students(student_id)
);


CREATE TABLE feedback (
    feedback_id INTEGER PRIMARY KEY AUTOINCREMENT,
    complaint_id INTEGER NOT NULL,
    student_id TEXT NOT NULL,
    feedback_text TEXT NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (complaint_id) REFERENCES complaints(complaint_id),
    FOREIGN KEY (student_id) REFERENCES students(student_id)
);