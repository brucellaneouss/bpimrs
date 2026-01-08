#!/usr/bin/env python3
import json
import sys

def predict_population(current_population, new_residents_this_month):
    """
    Simple population prediction based on current data and monthly growth.

    Args:
        current_population (int): Current total residents
        new_residents_this_month (int): Number of new residents added this month

    Returns:
        dict: Prediction results in JSON format
    """

    # Calculate monthly growth rate based on new residents
    monthly_growth_rate = new_residents_this_month / current_population if current_population > 0 else 0

    # Convert to annual growth rate (assuming consistent monthly growth)
    annual_growth_rate = monthly_growth_rate * 12

    # Apply a conservative adjustment (between 3-5% minimum growth)
    adjusted_growth_rate = max(annual_growth_rate, 0.03)  # Minimum 3% growth
    adjusted_growth_rate = min(adjusted_growth_rate, 0.05)  # Maximum 5% growth

    # Calculate projected population for next year
    projected_population = int(current_population * (1 + adjusted_growth_rate))

    # Calculate additional residents
    additional_residents = projected_population - current_population

    return {
        "current_population": current_population,
        "new_residents_this_month": new_residents_this_month,
        "monthly_growth_rate": round(monthly_growth_rate * 100, 2),
        "annual_growth_rate": round(adjusted_growth_rate * 100, 2),
        "projected_population": projected_population,
        "additional_residents": additional_residents,
        "prediction_year": "next_year"
    }

if __name__ == "__main__":
    try:
        # Read input from stdin (JSON format)
        input_data = json.loads(sys.stdin.read())

        current_population = int(input_data.get('current_population', 0))
        new_residents_this_month = int(input_data.get('new_residents_this_month', 0))

        # Generate prediction
        result = predict_population(current_population, new_residents_this_month)

        # Output result as JSON
        print(json.dumps(result, indent=2))

    except Exception as e:
        # Error handling
        error_result = {
            "error": str(e),
            "current_population": 0,
            "new_residents_this_month": 0,
            "monthly_growth_rate": 0,
            "annual_growth_rate": 0,
            "projected_population": 0,
            "additional_residents": 0,
            "prediction_year": "next_year"
        }
        print(json.dumps(error_result, indent=2))
