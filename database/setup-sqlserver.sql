-- Execute the complete script in SSMS. Uses a separate database.
IF DB_ID(N'RallyCourt') IS NULL
    EXEC('CREATE DATABASE RallyCourt');
GO
USE RallyCourt;
GO
IF OBJECT_ID(N'dbo.Users', N'U') IS NULL
BEGIN
    SET XACT_ABORT ON;
    BEGIN TRANSACTION;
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
INSERT INTO Users (id, name, role) VALUES (1, 'Gio Villadarez', 'player'), (2, 'Gio Villadarez', 'manager');
INSERT INTO Venues (id, name, location) VALUES (1, 'Baseline Club', 'Manila'), (2, 'Sideout House', 'Pasay');
INSERT INTO Courts (id, venue_id, name, surface) VALUES
    (1, 1, 'Center Court', 'Indoor hard court'),
    (2, 1, 'Court Two', 'Outdoor hard court'),
    (3, 2, 'The Yard', 'Covered hard court');
    -- Demo slots start tomorrow, Manila time, and each lasts one hour.
    DECLARE @day INT = 0, @court INT, @hour INT, @slot INT = 0;
    DECLARE @manilaToday DATE = CONVERT(DATE, SYSDATETIMEOFFSET() AT TIME ZONE 'Singapore Standard Time');
    WHILE @day < 60
    BEGIN
        SET @court = 1;
        WHILE @court <= 3
        BEGIN
            SET @hour = 9;
            WHILE @hour <= 17
            BEGIN
                SET @slot += 1;
                INSERT INTO CourtSlots VALUES (
                    @slot, @court, CONVERT(CHAR(10), DATEADD(DAY, @day + 1, @manilaToday), 23),
                    RIGHT('0' + CONVERT(VARCHAR(2), @hour), 2) + ':00'
                );
                SET @hour += 4;
            END;
            SET @court += 1;
        END;
        SET @day += 1;
    END;
    INSERT INTO OpenPlaySessions VALUES (3, 'Social doubles', 8, 2);
    COMMIT;
END;
GO
SELECT COUNT(*) AS DemoSlotCount FROM dbo.CourtSlots;
GO
