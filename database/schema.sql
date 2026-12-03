CREATE TABLE Users (
    id INT NOT NULL PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    role VARCHAR(10) NOT NULL CHECK (role IN ('player', 'manager'))
);
CREATE TABLE Venues (
    id INT NOT NULL PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    location VARCHAR(80) NOT NULL
);
CREATE TABLE Courts (
    id INT NOT NULL PRIMARY KEY,
    venue_id INT NOT NULL REFERENCES Venues(id),
    name VARCHAR(80) NOT NULL,
    surface VARCHAR(40) NOT NULL,
    UNIQUE (venue_id, name)
);
CREATE TABLE CourtSlots (
    id INT NOT NULL PRIMARY KEY,
    court_id INT NOT NULL REFERENCES Courts(id),
    play_date CHAR(10) NOT NULL,
    start_time CHAR(5) NOT NULL,
    UNIQUE (court_id, play_date, start_time)
);
CREATE TABLE Bookings (
    slot_id INT NOT NULL PRIMARY KEY REFERENCES CourtSlots(id),
    user_id INT NOT NULL REFERENCES Users(id)
);
CREATE TABLE OpenPlaySessions (
    slot_id INT NOT NULL PRIMARY KEY REFERENCES CourtSlots(id),
    title VARCHAR(80) NOT NULL,
    capacity INT NOT NULL CHECK (capacity BETWEEN 2 AND 16),
    created_by INT NOT NULL REFERENCES Users(id)
);
CREATE TABLE OpenPlayPlayers (
    slot_id INT NOT NULL REFERENCES OpenPlaySessions(slot_id),
    user_id INT NOT NULL REFERENCES Users(id),
    PRIMARY KEY (slot_id, user_id)
);
CREATE INDEX IX_CourtSlots_Date ON CourtSlots(play_date, start_time);
