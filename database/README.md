# Bincom Assessment Database Inspection Report (`bincomphptest`)

This document records the verified schema, relationships, row counts, and data anomalies observed directly in the imported `bincomphptest` MySQL/MariaDB database and `bincom_test.sql`.

---

## 1. Database & Table Overview

- **Database name:** `bincomphptest`
- **Observed server:** MariaDB `10.11.16` (dump originally exported from MySQL `5.1.36` on May 20, 2011)
- **Active SQL mode:** `NO_ZERO_IN_DATE,NO_ZERO_DATE,NO_ENGINE_SUBSTITUTION`

| Table | Engine | Primary Key | Row Count | Notes |
|---|---|---|---:|---|
| `agentname` | MyISAM | `name_id` (`int`, AI) | 4 | Links `pollingunit_uniqueid` `1` and `2` (orphaned; `polling_unit.uniqueid` starts at `8`) |
| `announced_lga_results` | InnoDB | `result_id` (`int`, AI) | 225 | 25 LGAs × 9 parties (`11,469,573` total); `lga_name` stores numeric `lga_id` as string. **Must not** be used for Requirement 2 |
| `announced_pu_results` | InnoDB | `result_id` (`int`, AI) | 150 | Covers 18 polling units (`uniqueid` `8..27`, excluding `14` and `17`); `88,805` total votes |
| `announced_state_results` | InnoDB | `result_id` (`int`, AI) | 0 | Empty in historical dump |
| `announced_ward_results` | InnoDB | `result_id` (`int`, AI) | 0 | Empty in historical dump |
| `lga` | InnoDB | `uniqueid` (`int`, AI) | 25 | All 25 LGAs belong to `state_id = 25` (`Delta`). Note `lga_id != uniqueid` for 23 of 25 rows |
| `party` | MyISAM | `id` (`int`, AI) | 9 | `PDP, DPP, ACN, PPA, CDC, JP, ANPP, LABOUR, CPP` |
| `polling_unit` | InnoDB | `uniqueid` (`int`, AI) | 272 | IDs `8..279`; `102` named PUs (`8..109`), `170` coordinate-only rows (`110..279`) |
| `states` | InnoDB | `state_id` (`int`) | 37 | 36 Nigerian states + Abuja (`state_id` `1..37` excluding `11`, plus `251` Lagos) |
| `ward` | InnoDB | `uniqueid` (`int`, AI) | 263 | All wards belong to Delta State LGAs (`lga_id` in `1..35`) |

---

## 2. Verified Key Relationships

- **State → LGA:** `states.state_id = lga.state_id` (only `state_id = 25` Delta has LGAs).
- **LGA → Ward:** `lga.lga_id = ward.lga_id` (use `lga.lga_id`, **never** `lga.uniqueid`).
- **LGA → Polling Unit:** `lga.lga_id = polling_unit.lga_id` (use `lga.lga_id`, **never** `lga.uniqueid`).
- **Polling Unit → Ward:** `polling_unit.uniquewardid = ward.uniqueid` (primary reliable 1:1 link; see anomaly #1 below).
- **Polling Unit → Results:** `polling_unit.uniqueid = CAST(announced_pu_results.polling_unit_uniqueid AS UNSIGNED)` (validated numeric `REGEXP '^[0-9]+$'`).

---

## 3. Critical Historical Data Anomalies

### A. Ward Identification & Join Multiplication Hazard
1. **`ward.ward_id = 0` in 5 LGAs:** All 52 wards across LGAs `31` (Bomadi, 10), `32` (Burutu, 10), `33` (Warri North, 10), `34` (Warri South, 12), and `35` (Warri South West, 10) have `ward_id = 0`.
2. **Duplicate `(lga_id, ward_id)` pairs:** `(lga_id=2, ward_id=2)`, `(lga_id=15, ward_id=7)`, and `(lga_id=21, ward_id=6)` each appear twice in `ward`.
3. **Why `polling_unit.uniquewardid = ward.uniqueid` is critical:**
   - Joining `polling_unit` to `ward` solely on `(ward_id, lga_id)` produces **10×–12× Cartesian row multiplication** for PUs `80–82, 90–104, 106–108` and **0 matches** for PUs `11, 17, 20, 25–26, 28, 31, 34–40, 42` (whose `pu.ward_id` is non-zero while `ward.ward_id = 0`).
   - Every single one of the `102` named polling units (`uniqueid` `8..109`) has `polling_unit.uniquewardid` pointing cleanly 1-to-1 to `ward.uniqueid`.
   - Meanwhile, LGA vote aggregation (`announced_pu_results` → `polling_unit`) never joins `ward`, eliminating any possibility of row multiplication in vote sums.
4. **Cross-LGA / Mismatched Ward References:**
   - PU `16` (`school in ethiope west`, `polling_unit_number = DT0607005`) has `lga_id = 7` (Ika North-East), `ward_id = 7`, and `uniquewardid = 59` (`Oghara I`, which belongs to `lga_id = 6` Ethiope West).
   - PU `15` (`Effurun 2 in Uvwie`) has `ward_id = 1` but `uniquewardid = 224` (`Effurun Ii`, `ward_id = 2`).
   - NaijaVote preserves `pu.lga_id` as authoritative for LGA aggregation and flags cross-LGA ward mismatches transparently without modifying historical records.

### B. `lga.uniqueid` vs `lga.lga_id`
For 23 of the 25 LGAs, `lga.uniqueid != lga.lga_id` (e.g., `Ethiope West` has `uniqueid = 4` and `lga_id = 6`; `Uvwie` has `uniqueid = 20` and `lga_id = 22`). All joins and filters strictly use `lga.lga_id`.

### C. Duplicate Submission Batches in `announced_pu_results`
- `polling_unit_uniqueid = '10'` (`Ishere Primary School  Aghara`, Ughelli North) contains **14 rows** across **2 entry batches**:
  - Batch 1 (`result_id` `123..128`): 6 parties entered by `Kingsley` at `2011-04-26 16:52:26`.
  - Batch 2 (`result_id` `148..155`): 8 parties entered by `Joseph Ogurume-christopher` at `2011-04-26 17:26:20`.
- Six parties (`PDP, DPP, ACN, PPA, CDC, JP`) have two rows for PU `10`.
- NaijaVote sums `party_score` per party in both PU and LGA totals (`8,606` for PU `10`, contributing to `12,280` for Ughelli North) so PU and LGA figures reconcile cleanly, while displaying an explicit audit notice and expandable raw submission log on the PU results view.

### D. `LABOUR` vs `LABO` Party Abbreviation (`CHAR(4)`)
- The `party` table defines 9 parties with `partyid = 'LABOUR'` (6 characters) and `partyname = 'LABOUR'`.
- `announced_pu_results.party_abbreviation` (and `announced_lga_results.party_abbreviation`) is `CHAR(4)`.
- All 13 historical PU rows (and 25 LGA rows) for Labour Party store `'LABO'`.
- NaijaVote uses an explicit, verified bidirectional mapping (`LABOUR` ↔ `LABO` → `Labour Party`) rather than blindly truncating arbitrary strings, while preserving `'LABO'` in database storage.

### E. Coordinate-Only Polling Unit Stubs (`uniqueid` `110..279`)
- `170` rows in `polling_unit` (`uniqueid` `110..279`) have `polling_unit_id = 0`, `ward_id = 0`, `lga_id = 0`, `uniquewardid = 0`, blank name/number/user/IP, and `'0000-00-00 00:00:00'` for `date_entered`, containing only `lat` and `long` GPS coordinates.
- Listings and counts clearly distinguish total rows (`272`), named/located polling units (`102`), and unattributed stubs (`170`).

### F. Zero-Date Legacy Values & `NOT NULL` Constraints
- Rows in `lga`, `ward`, and `polling_unit` (`uniqueid >= 59`) store `'0000-00-00 00:00:00'` in `date_entered`.
- All write operations supply valid `Y-m-d H:i:s` timestamps (`NO_ZERO_DATE` safe) and explicitly populate `polling_unit.polling_unit_id` (`NOT NULL`, no default).
- All read operations safely treat `'0000-00-00 00:00:00'` as unrecorded legacy dates.
