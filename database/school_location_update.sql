-- Update existing student drop-off coordinates to the official school location.
-- Buruuj Technical School
-- Google Maps: https://maps.app.goo.gl/BFMCWtTxWBAYmnuj9

USE `buruug_bus`;

UPDATE students
SET dropoff_lat = 2.05903930,
    dropoff_lng = 45.23581280;
