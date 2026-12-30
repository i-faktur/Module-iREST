-- Copyright (C) 2026 I-Motion SARL
--
-- This program is free software: you can redistribute it and/or modify
-- it under the terms of the GNU General Public License as published by
-- the Free Software Foundation, either version 3 of the License, or
-- (at your option) any later version.
--
-- This program is distributed in the hope that it will be useful,
-- but WITHOUT ANY WARRANTY; without even the implied warranty of
-- MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
-- GNU General Public License for more details.
--
-- You should have received a copy of the GNU General Public License
-- along with this program. If not, see <https://www.gnu.org/licenses/>.
--
-- Lines this module added to a dictionary of Dolibarr from a public register of i-REST (irest:ADR-0015), as it wrote
-- them: what the user changed or removed since is told from them. No entity: the dictionaries have none.

CREATE TABLE llx_irest_register_line (
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	register varchar(32) NOT NULL,
	line_key varchar(32) NOT NULL,
	zip varchar(10) NOT NULL,
	town varchar(180) NOT NULL,
	fk_county integer,
	fk_pays integer NOT NULL,
	active tinyint DEFAULT 1 NOT NULL
) ENGINE=innodb;
